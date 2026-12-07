<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PresentsTransfers;
use App\Concerns\ReadsListQuery;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Services\Billing\BillingException;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServiceMover;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Hosting that moves from one server to another. */
class TransferController extends Controller
{
    use PresentsTransfers, ReadsListQuery;

    public function __construct(private readonly ServiceMover $mover) {}

    public function index(Request $request): Response
    {
        $list = $this->listQuery($request, ['attention', ...array_column(TransferStatus::cases(), 'value')], ['created_at']);
        $transfers = ServiceTransfer::query()->with(['service', 'user', 'fromServer', 'toServer', 'extraServer'])
            ->when($list['filter'] === 'attention', ServiceTransfer::needingAttention(...))
            ->when(TransferStatus::tryFrom($list['filter']), fn (Builder $query, TransferStatus $status) => $query->where('status', $status))
            ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['sites'], $list['search']))
            ->tap(fn (Builder $query) => $this->sortList($query, $list))
            ->paginate(30)->withQueryString();
        $counts = ServiceTransfer::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/transfers/Index', [
            'transfers' => $transfers->through(fn (ServiceTransfer $transfer) => [
                ...$this->transferRow($transfer),
                'service' => $transfer->service->only(['id', 'plan_name']),
                'customer' => $transfer->user->only(['name', 'email']),
            ]),
            'list' => $list,
            'counts' => [
                '' => (int) $counts->sum(),
                'attention' => ServiceTransfer::query()->tap(ServiceTransfer::needingAttention(...))->count(),
                ...array_map(intval(...), $counts->all()),
            ],
        ]);
    }

    public function store(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['server_id' => ['required', 'integer', 'exists:servers,id']]);
        $to = Server::query()->findOrFail((int) $data['server_id']);
        $this->attempt(function () use ($request, $service, $to): void {
            $this->mover->check($service->server ?? throw new BillingException(__('The server of this service was removed.')), $to);
            $this->mover->start($service, $to, $request->user());
        });

        return $this->done($service, __('The websites are being copied. The hosting keeps working on the old server.'));
    }

    public function again(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        $onlyMail = $request->boolean('only_mail');
        $this->attempt(fn () => $this->mover->runAgain($transfer, $onlyMail));

        return $this->done($transfer->service, $onlyMail ? __('New mail is being copied.') : __('The websites are being copied.'));
    }

    public function confirm(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        $request->validate(['checked' => ['accepted']], ['checked.accepted' => __('Check the websites and the DNS first.')]);
        $this->attempt(fn () => $this->mover->confirm($transfer, $request->user()));

        return $this->closed($transfer, __('The hosting is now on the new server.'));
    }

    public function cancel(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        $this->attempt(fn () => $this->mover->cancel($transfer, $request->user()));

        return $this->closed($transfer, __('The move was cancelled. The hosting stays where it is.'));
    }

    public function close(ServiceTransfer $transfer): RedirectResponse
    {
        $this->attempt(fn () => $this->mover->closeUnused($transfer));

        return $this->done($transfer->service, __('The unused account is closed.'));
    }

    /** The move itself is done, also when the account that is left cannot be closed now. */
    private function closed(ServiceTransfer $transfer, string $message): RedirectResponse
    {
        try {
            $this->mover->closeUnused($transfer);
        } catch (BillingException|ProvisioningException $e) {
            return $this->done($transfer->service, __(':message The unused account could not be closed: :problem', ['message' => $message, 'problem' => $e->getMessage()]), 'warning');
        }

        return $this->done($transfer->service, $message);
    }

    /** @param callable(): mixed $action */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (BillingException|ProvisioningException $e) {
            throw ValidationException::withMessages(['service' => $e->getMessage()]);
        }
    }

    private function done(Service $service, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.services.show', $service);
    }
}
