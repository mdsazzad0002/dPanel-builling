<?php

namespace App\Services\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\DomainChanged;
use App\Services\Billing\BillingException;
use App\Services\Billing\PaymentRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes a domain. One change at a time for each name.
 *
 * Registering costs money and cannot be undone, so a repeat first looks if the
 * last try did work. A BillingException is for the person at the screen; a
 * RegistrarException comes from the registrar.
 */
class DomainManager
{
    /** A renewal adds at least a year; less is only another way to write the same date. */
    private const RENEWED_MONTHS = 6;

    public function __construct(private readonly RegistrarManager $registrars, private readonly PaymentRecorder $payments) {}

    /** Does what a paid order is for. Doing it twice changes nothing. */
    public function fulfil(DomainOrder $order): void
    {
        $domain = $order->domain ?? throw new BillingException(__('This order has no domain.'));

        $this->exclusively($domain, function (Domain $domain) use ($order): void {
            $order->refresh();
            if (! $this->isWaiting($order)) {
                return;
            }
            $this->mustBeOpen($domain, $order);
            $this->claim($domain);
            $registrar = $this->registrars->automatic($domain->registrar)
                ?? throw new BillingException(__('Do this by hand at the registrar, then mark it as done.'));

            match ($order->action) {
                DomainAction::Register => $this->register($registrar, $domain, $order),
                DomainAction::Transfer => $this->transfer($registrar, $domain, $order),
                DomainAction::Renew => $this->renew($registrar, $domain, $order),
            };
        });
    }

    /** The staff did it themselves at the registrar. */
    public function markDone(DomainOrder $order, User $staff, CarbonImmutable $expiresAt): void
    {
        $domain = $order->domain ?? throw new BillingException(__('This order has no domain.'));

        $this->exclusively($domain, function (Domain $domain) use ($order, $staff, $expiresAt): void {
            $order->refresh();
            if (! $this->isWaiting($order)) {
                throw new BillingException(__('This order is not waiting.'));
            }
            $this->mustBeOpen($domain, $order);
            $this->claim($domain);
            $this->finish($domain, $order, [
                'status' => $expiresAt->isFuture() ? DomainStatus::Active : DomainStatus::Expired,
                'expires_at' => $expiresAt,
                'registered_at' => $domain->registered_at ?? now(),
                'nameservers' => $domain->nameservers ?? $order->nameservers,
            ], $staff, 'By hand');
        });
    }

    /** @param list<string> $nameservers cleaned and valid */
    public function setNameservers(Domain $domain, array $nameservers, User $by): void
    {
        $this->exclusively($domain, function (Domain $domain) use ($nameservers, $by): void {
            $this->activeAt($domain)->setNameservers($domain->name, $nameservers);
            $this->change($domain, ['nameservers' => $nameservers], 'nameservers_changed', $by, implode(', ', $nameservers));
            $domain->user->notify(new DomainChanged($domain, 'nameservers_changed'));
        });
    }

    public function setLock(Domain $domain, bool $locked, User $by): void
    {
        $this->exclusively($domain, function (Domain $domain) use ($locked, $by): void {
            $this->activeAt($domain)->setLock($domain->name, $locked);
            $this->change($domain, ['is_locked' => $locked], $locked ? 'locked' : 'unlocked', $by);
            if (! $locked) {
                $domain->user->notify(new DomainChanged($domain, 'unlocked'));
            }
        });
    }

    /** Whoever has this code can take the domain away, so the owner always hears of it. */
    public function authCode(Domain $domain, User $by): string
    {
        $code = $this->activeAt($domain)->authCode($domain->name);
        $domain->events()->create(['user_id' => $by->id, 'action' => 'code_shown']);
        $domain->user->notify(new DomainChanged($domain, 'code_shown'));

        return $code;
    }

    public function setAutoRenew(Domain $domain, bool $autoRenew, User $by): void
    {
        $this->exclusively($domain, function (Domain $domain) use ($autoRenew, $by): void {
            $this->change($domain, ['auto_renew' => $autoRenew], $autoRenew ? 'renewal_on' : 'renewal_off', $by);
        });
    }

    /** Takes over what the registrar says now, and the passing of time. */
    public function sync(Domain $domain): void
    {
        $this->exclusively($domain, function (Domain $domain): void {
            if (! $this->canBeSynced($domain)) {
                return;
            }
            $found = $this->registrars->automatic($domain->registrar)?->find($domain->name);
            $values = ['synced_at' => now()];
            $expiresAt = $domain->expires_at;

            if ($found?->isActive === true) {
                $expiresAt = $found->expiresAt ?? $expiresAt;
                $values += [
                    'expires_at' => $expiresAt,
                    'nameservers' => $found->nameservers ?: $domain->nameservers,
                    'is_locked' => $found->isLocked ?? $domain->is_locked,
                    'registered_at' => $domain->registered_at ?? $found->registeredAt,
                ];
            }
            if ($domain->status === DomainStatus::Transferring && $found?->isActive !== true) {
                $domain->update($values);

                return;
            }

            $status = $expiresAt?->isPast() ? DomainStatus::Expired : DomainStatus::Active;
            if ($status === $domain->status) {
                $domain->update($values);

                return;
            }
            $this->change($domain, $values + ['status' => $status], $status === DomainStatus::Expired ? 'expired' : 'active', null);
            $domain->user->notify(new DomainChanged($domain, $status === DomainStatus::Expired ? 'expired' : 'active'));
        });
    }

    /** It is no longer with us. Nothing happens at the registrar. */
    public function close(Domain $domain, User $staff, ?string $note): void
    {
        $this->exclusively($domain, function (Domain $domain) use ($staff, $note): void {
            if ($domain->status === DomainStatus::Closed) {
                throw new BillingException(__('This domain is already closed.'));
            }
            $this->change($domain, ['status' => DomainStatus::Closed, 'claim' => null, 'auto_renew' => false], 'closed', $staff, $note);

            $orders = $domain->orders()->tap(DomainOrder::open(...))->pluck('order_id');
            foreach (Invoice::query()->where('status', InvoiceStatus::Unpaid)->whereIn('order_id', $orders)->get() as $invoice) {
                // With a payment on it, it stays for the staff.
                rescue(fn () => $this->payments->cancel($invoice), report: fn (\Throwable $e) => ! $e instanceof BillingException);
            }
        });
    }

    public function canBeSynced(Domain $domain): bool
    {
        return in_array($domain->status, [DomainStatus::Active, DomainStatus::Expired, DomainStatus::Transferring], true);
    }

    /** Can the customer change nameservers and the lock themselves? */
    public function canBeManaged(Domain $domain): bool
    {
        return $domain->status === DomainStatus::Active && $this->registrars->automatic($domain->registrar) !== null;
    }

    private function register(AutomaticRegistrar $registrar, Domain $domain, DomainOrder $order): void
    {
        $found = $registrar->find($domain->name);
        if ($order->started_at === null) {
            $this->mustNotBeThere($found);
            $owner = Contact::from($order->contact ?? []);
            $order->update(['started_at' => now()]);
            $registrar->register($domain->name, $order->years, $order->nameservers ?? [], $owner);
            $found = $registrar->find($domain->name);
        } elseif ($found === null) {
            $registrar->register($domain->name, $order->years, $order->nameservers ?? [], Contact::from($order->contact ?? []));
            $found = $registrar->find($domain->name);
        }
        if ($found?->isActive !== true || $found->expiresAt === null) {
            throw new RegistrarException('The registrar has the order, but the domain is not active yet. Look at the balance of your account there.');
        }
        $this->finish($domain, $order, [
            'status' => DomainStatus::Active,
            'registered_at' => $found->registeredAt ?? now(),
            'expires_at' => $found->expiresAt,
            'nameservers' => $found->nameservers ?: $order->nameservers,
            'is_locked' => $found->isLocked,
            'synced_at' => now(),
        ]);
    }

    private function transfer(AutomaticRegistrar $registrar, Domain $domain, DomainOrder $order): void
    {
        $found = $registrar->find($domain->name);
        if ($order->started_at === null) {
            $this->mustNotBeThere($found);
        }
        if ($found === null) {
            $owner = Contact::from($order->contact ?? []);
            $order->update(['started_at' => now()]);
            $registrar->transfer($domain->name, (string) $order->auth_code, $order->nameservers ?? [], $owner);
        }
        // The rest is up to the old registrar; sync() sees when it has arrived.
        $this->finish($domain, $order, ['status' => DomainStatus::Transferring, 'nameservers' => $order->nameservers]);
    }

    private function renew(AutomaticRegistrar $registrar, Domain $domain, DomainOrder $order): void
    {
        $before = $order->expires_before;
        $now = $this->expiryOf($registrar, $domain);
        if ($order->started_at === null || $before === null) {
            $before = $now;
            $order->update(['started_at' => now(), 'expires_before' => $before]);
        }
        $enough = $before->addMonths(self::RENEWED_MONTHS);
        if ($now->lessThan($enough)) {
            $registrar->renew($domain->name, $order->years, $before);
            $now = $this->expiryOf($registrar, $domain);
            if ($now->lessThan($enough)) {
                throw new RegistrarException('The registrar has the renewal, but the end date is still the old one. Look at the balance of your account there.');
            }
        }
        $this->finish($domain, $order, ['status' => DomainStatus::Active, 'expires_at' => $now, 'synced_at' => now()]);
    }

    private function expiryOf(AutomaticRegistrar $registrar, Domain $domain): CarbonImmutable
    {
        return $registrar->find($domain->name)->expiresAt
            ?? throw new BillingException(__('This domain is not in our account at the registrar.'));
    }

    /** It could be somebody else's, whom this system does not know. */
    private function mustNotBeThere(?RegistrarDomain $found): void
    {
        if ($found !== null) {
            throw new BillingException(__('This domain was already in our account at the registrar. Find out whose it is before you mark it as done.'));
        }
    }

    private function isWaiting(DomainOrder $order): bool
    {
        return $order->fulfilled_at === null && $order->order->status === OrderStatus::Paid;
    }

    private function mustBeOpen(Domain $domain, DomainOrder $order): void
    {
        $allowed = $order->action === DomainAction::Renew ? [DomainStatus::Active, DomainStatus::Expired] : [DomainStatus::Pending];
        if (! in_array($domain->status, $allowed, true)) {
            throw new BillingException(__('This is not possible: the domain is :status.', ['status' => $domain->status->value]));
        }
    }

    private function claim(Domain $domain): void
    {
        if ($domain->claim !== null) {
            return;
        }
        try {
            DB::transaction(fn () => $domain->update(['claim' => $domain->name]));
        } catch (UniqueConstraintViolationException) {
            $domain->refresh();
            throw new BillingException(__('Another customer got this domain first. This one may need a refund.'));
        }
    }

    /** @param array<string, mixed> $values */
    private function finish(Domain $domain, DomainOrder $order, array $values, ?User $by = null, ?string $note = null): void
    {
        $action = match ($order->action) {
            DomainAction::Register => 'registered',
            DomainAction::Transfer => $values['status'] === DomainStatus::Transferring ? 'transfer_started' : 'active',
            DomainAction::Renew => 'renewed',
        };
        DB::transaction(function () use ($domain, $order, $values, $action, $by, $note): void {
            $this->change($domain, $values, $action, $by, $note);
            $order->update(['fulfilled_at' => now(), 'error' => null, 'auth_code' => null]);
        });
        $domain->user->notify(new DomainChanged($domain, $action));
    }

    /** @param array<string, mixed> $values */
    private function change(Domain $domain, array $values, string $action, ?User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($domain, $values, $action, $by, $note): void {
            $domain->update($values);
            $domain->events()->create(['user_id' => $by?->id, 'action' => $action, 'note' => $note === null ? null : mb_substr($note, 0, 500)]);
        });
    }

    private function activeAt(Domain $domain): AutomaticRegistrar
    {
        if ($domain->status !== DomainStatus::Active) {
            throw new BillingException(__('This is not possible: the domain is :status.', ['status' => $domain->status->value]));
        }

        return $this->registrars->automatic($domain->registrar) ?? throw new BillingException(__('We do this by hand for this domain. Contact us.'));
    }

    /** @param callable(Domain): void $action gets the domain as it is now */
    private function exclusively(Domain $domain, callable $action): void
    {
        try {
            Cache::lock("domain:{$domain->name}", 180)->block(5, function () use ($domain, $action): void {
                $action($domain->refresh());
            });
        } catch (LockTimeoutException) {
            throw new RegistrarException('Another change of this domain is still running. Try again in a minute.');
        }
    }
}
