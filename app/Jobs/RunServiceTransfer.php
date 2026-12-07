<?php

namespace App\Jobs;

use App\Models\ServiceTransfer;
use App\Notifications\ServiceNeedsAttention;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceMover;
use App\Support\StaffAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Does one short piece of moving hosting to another server, then queues the
 * next: so other work gets its turn while gigabytes are copied.
 */
class RunServiceTransfer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> less than the ten minutes after which billing:fulfil-orders queues it again */
    public array $backoff = [30, 60, 180, 300];

    /** Less than `retry_after` in config/queue.php, or a second worker takes it too. */
    public int $timeout = 80;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ServiceTransfer $transfer) {}

    public function handle(ServiceMover $mover): void
    {
        $lock = Cache::lock("service-transfer:{$this->transfer->id}", 85);
        if (! $lock->get()) {
            // Another worker is at it, and that one queues the next piece.
            return;
        }
        try {
            $wait = $mover->advance($this->transfer);
        } catch (BillingException|ValidationException $e) {
            $this->fail($e);

            return;
        } catch (ProvisioningException $e) {
            // dPanel said no: asking again does not help.
            if ($e->fromPanel && in_array($e->status, [401, 403, 404, 409, 422], true)) {
                $this->fail($e);

                return;
            }
            throw $e;
        } finally {
            $lock->release();
        }
        if ($wait !== null) {
            self::dispatch($this->transfer)->delay($wait);
        }
    }

    public function failed(?Throwable $e): void
    {
        $isKnown = $e instanceof ProvisioningException || $e instanceof BillingException || $e instanceof ValidationException;
        $problem = $isKnown ? $e->getMessage() : 'Something went wrong; see the log.';
        if (! app(ServiceMover::class)->failed($this->transfer, $problem)) {
            return;
        }
        $service = $this->transfer->service;
        $service->events()->create(['action' => 'move_failed', 'note' => mb_substr($problem, 0, 500)]);
        StaffAlert::send(new ServiceNeedsAttention($service, $problem, 'Moving this hosting to another server has stopped. It still works on the old server.'));
    }
}
