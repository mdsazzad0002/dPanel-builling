<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\ReadsListQuery;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    use ReadsListQuery;

    private const LOGINS = ['login', 'login.as', 'login.failed'];

    public function __invoke(Request $request): Response
    {
        $list = $this->listQuery($request, ['changes', 'logins', 'failed'], []);
        $filtered = fn (string $filter) => ActivityLog::query()
            ->when($filter === 'changes', fn (Builder $query) => $query->whereNotIn('action', self::LOGINS))
            ->when($filter === 'logins', fn (Builder $query) => $query->whereIn('action', self::LOGINS))
            ->when($filter === 'failed', fn (Builder $query) => $query->where('action', 'login.failed'));

        return Inertia::render('admin/activity/Index', [
            'logs' => $filtered($list['filter'])->with(['user', 'impersonator'])
                ->tap(fn (Builder $query) => $this->searchWithCustomer($query, ['action', 'subject', 'ip'], $list['search']))
                ->latest('id')->paginate(50)->withQueryString()->through(fn (ActivityLog $log) => [
                    ...$log->only(['id', 'action', 'subject', 'ip']),
                    'user' => $log->user?->only(['id', 'name', 'email']),
                    'impersonator' => $log->impersonator?->name,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
            'list' => $list,
            'counts' => collect(['', 'changes', 'logins', 'failed'])->mapWithKeys(fn (string $filter) => [$filter => $filtered($filter)->count()]),
        ]);
    }
}
