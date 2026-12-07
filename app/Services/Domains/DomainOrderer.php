<?php

namespace App\Services\Domains;

use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Enums\OrderStatus;
use App\Models\ClientProfile;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Tld;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceMaker;
use App\Services\Billing\Quote;
use Illuminate\Support\Facades\DB;

/** Orders for registrations, transfers and renewals. Coupons are for hosting only. */
class DomainOrderer
{
    /** No registry sells more than ten years ahead. */
    private const MOST_YEARS = 10;

    public function __construct(private readonly InvoiceMaker $invoices, private readonly DomainSearch $search) {}

    /** Null when we do not sell that. A transfer is always one year. */
    public function quote(Tld $tld, DomainAction $action, int $years, Currency $currency, ?string $country): ?Quote
    {
        $price = $tld->priceIn($currency)?->for($action);
        $isPossible = $years >= 1 && $years <= ($action === DomainAction::Transfer ? 1 : $tld->max_years);

        return $price !== null && $isPossible ? Quote::of($price * $years, $currency, $country) : null;
    }

    /**
     * A registration, or a transfer when there is an auth code.
     *
     * @param  DomainName  $name  with an ending that is for sale
     * @param  list<string>  $nameservers  cleaned and valid
     * @param  array<string, string|null>  $details  billing details; also the owner of the domain
     * @param  int  $expectedTotal  what the customer saw when they agreed
     */
    public function order(User $user, DomainName $name, int $years, Currency $currency, array $nameservers, ?string $authCode, array $details, int $expectedTotal): Invoice
    {
        $tld = $name->tld ?? throw new BillingException(__('We do not sell this ending.'));
        $action = $authCode === null ? DomainAction::Register : DomainAction::Transfer;
        $found = $this->search->check($name->label, collect([$tld]), fresh: true)[$tld->name];
        if ($action === DomainAction::Register && ! $found->canBeOrdered()) {
            throw new BillingException(__('This domain cannot be registered now. Search again.'));
        }

        $invoice = DB::transaction(function () use ($user, $name, $tld, $action, $years, $currency, $nameservers, $authCode, $details, $expectedTotal): Invoice {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $domain = $name->toString();
            if (Domain::query()->where('claim', $domain)->exists()) {
                throw new BillingException(__('This domain is already with us.'));
            }
            $isOrdered = DomainOrder::query()->where('name', $domain)->tap(DomainOrder::open(...))
                ->whereHas('order', fn ($query) => $query->where('user_id', $user->id))
                ->where(fn ($query) => $query->whereNull('domain_id')->orWhereHas('domain', fn ($query) => $query->where('status', '!=', DomainStatus::Closed)))
                ->exists();
            if ($isOrdered) {
                throw new BillingException(__('You have already ordered this domain. Look at your invoices.'));
            }
            $quote = $this->agreed($this->quote($tld, $action, $years, $currency, $details['country'] ?? null), $expectedTotal);
            $user->profile()->updateOrCreate([], $details);

            $order = $user->orders()->create(['status' => OrderStatus::Pending, 'currency' => $currency, 'total' => $quote->total]);
            $order->domainOrders()->create([
                'tld_id' => $tld->id,
                'action' => $action,
                'name' => $domain,
                'registrar' => $tld->registrar,
                'years' => $years,
                'amount' => $quote->subtotal,
                'nameservers' => $nameservers,
                'contact' => ['name' => $user->name, 'email' => $user->email, ...$details],
                'auth_code' => $authCode,
            ]);

            return $this->invoices->make($user, $order, $quote, [$this->line($action, $domain, $years, $quote)], $details);
        });
        $user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }

    /** @return array<int, Quote> by years; empty when it cannot be renewed now */
    public function renewals(Domain $domain): array
    {
        if (! in_array($domain->status, [DomainStatus::Active, DomainStatus::Expired], true) || $domain->tld === null || $domain->expires_at === null || $this->openRenewal($domain) !== null) {
            return [];
        }
        $ahead = max(0, (int) ceil(now()->diffInYears($domain->expires_at)));
        $quotes = [];
        for ($years = 1; $years <= min($domain->tld->max_years, self::MOST_YEARS - $ahead); $years++) {
            $quote = $this->quote($domain->tld, DomainAction::Renew, $years, $domain->currency, $domain->user->profile?->country);
            if ($quote !== null) {
                $quotes[$years] = $quote;
            }
        }

        return $quotes;
    }

    /** @param int|null $expectedTotal what the customer saw; null when nobody was asked */
    public function renew(Domain $domain, int $years, ?int $expectedTotal): Invoice
    {
        $invoice = DB::transaction(function () use ($domain, $years, $expectedTotal): Invoice {
            $user = User::query()->lockForUpdate()->findOrFail($domain->user_id);
            $domain = Domain::query()->lockForUpdate()->findOrFail($domain->id);
            $quote = $this->agreed($this->renewals($domain)[$years] ?? null, $expectedTotal);

            $order = $user->orders()->create(['status' => OrderStatus::Pending, 'currency' => $domain->currency, 'total' => $quote->total]);
            $order->domainOrders()->create([
                'domain_id' => $domain->id,
                'tld_id' => $domain->tld_id,
                'action' => DomainAction::Renew,
                'name' => $domain->name,
                'registrar' => $domain->registrar,
                'years' => $years,
                'amount' => $quote->subtotal,
            ]);

            return $this->invoices->make($user, $order, $quote, [$this->line(DomainAction::Renew, $domain->name, $years, $quote)], $user->profile?->only(ClientProfile::FIELDS) ?? []);
        });
        $invoice->user->notify(new InvoiceCreated($invoice));

        return $invoice;
    }

    /** A renewal that waits for its payment, or is paid and not done yet. */
    public function openRenewal(Domain $domain): ?DomainOrder
    {
        return $domain->orders()->where('action', DomainAction::Renew)->tap(DomainOrder::open(...))->first();
    }

    private function agreed(?Quote $quote, ?int $expectedTotal): Quote
    {
        if ($quote === null) {
            throw new BillingException(__('This is not possible now.'));
        }

        return $expectedTotal === null || $quote->total === $expectedTotal
            ? $quote
            : throw new BillingException(__('The price has changed. Check the new total and order again.'));
    }

    /** @return array{description: string, amount: int} */
    private function line(DomainAction $action, string $name, int $years, Quote $quote): array
    {
        return ['description' => "{$action->label()} of {$name}, {$years} ".($years === 1 ? 'year' : 'years'), 'amount' => $quote->subtotal];
    }
}
