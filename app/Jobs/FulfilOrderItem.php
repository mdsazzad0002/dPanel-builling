<?php

namespace App\Jobs;

use App\Enums\OrderItemKind;
use App\Enums\ServiceStatus;
use App\Models\OrderItem;
use App\Notifications\ServiceNeedsAttention;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceManager;
use App\Support\StaffAlert;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Makes the account, or changes the plan, that a customer paid for. */
class FulfilOrderItem implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    /** Less than `retry_after` in config/queue.php, or a second worker takes it too. */
    public int $timeout = 75;

    public int $uniqueFor = 7200;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly OrderItem $item) {}

    public function uniqueId(): string
    {
        return (string) $this->item->id;
    }

    public function handle(ServiceManager $services): void
    {
        try {
            $services->fulfil($this->item);
        } catch (BillingException $e) {
            $this->fail($e);
        } catch (ProvisioningException $e) {
            // The server said no (the email is taken, the package is gone): asking again does not help.
            if ($e->fromPanel && in_array($e->status, [404, 409, 422], true)) {
                $this->fail($e);

                return;
            }
            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $problem = $e instanceof ProvisioningException || $e instanceof BillingException ? $e->getMessage() : 'Something went wrong; see the log.';
        $this->item->refresh()->update(['error' => mb_substr($problem, 0, 500)]);

        $service = $this->item->service;
        if ($service === null) {
            return;
        }
        if ($this->item->kind === OrderItemKind::New && $service->status === ServiceStatus::Pending) {
            $service->update(['status' => ServiceStatus::Failed]);
        }
        $service->events()->create(['action' => 'failed', 'note' => mb_substr($problem, 0, 500)]);
        StaffAlert::send(new ServiceNeedsAttention($service, $problem));
    }
}
