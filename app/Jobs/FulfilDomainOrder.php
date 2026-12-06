<?php

namespace App\Jobs;

use App\Models\DomainOrder;
use App\Notifications\DomainNeedsAttention;
use App\Services\Billing\BillingException;
use App\Services\Domains\DomainManager;
use App\Services\Domains\RegistrarException;
use App\Support\StaffAlert;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Registers, transfers or renews a domain that a customer paid for. */
class FulfilDomainOrder implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    /** Less than `retry_after` in config/queue.php, or a second worker takes it too. */
    public int $timeout = 75;

    public int $uniqueFor = 7200;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly DomainOrder $item) {}

    public function uniqueId(): string
    {
        return (string) $this->item->id;
    }

    public function handle(DomainManager $domains): void
    {
        try {
            $domains->fulfil($this->item);
        } catch (BillingException $e) {
            $this->fail($e);
        } catch (RegistrarException $e) {
            if ($e->refused) {
                $this->fail($e);

                return;
            }
            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $problem = $e instanceof RegistrarException || $e instanceof BillingException ? $e->getMessage() : 'Something went wrong; see the log.';
        $this->item->refresh()->update(['error' => mb_substr($problem, 0, 500)]);

        $domain = $this->item->domain;
        if ($domain !== null) {
            $domain->events()->create(['action' => 'waiting', 'note' => mb_substr($problem, 0, 500)]);
            StaffAlert::send(new DomainNeedsAttention($domain, $this->item, $problem));
        }
    }
}
