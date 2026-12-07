<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

/** The filter, search and order of a list, as they are in its address. */
trait ReadsListQuery
{
    /**
     * @param  list<string>  $filters
     * @param  list<string>  $sorts  columns
     * @return array{filter: string, search: string, sort: string, direction: 'asc'|'desc'} empty when not asked for
     */
    protected function listQuery(Request $request, array $filters, array $sorts): array
    {
        // A query can also be an array.
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? trim(mb_scrub($value)) : '';

        return [
            'filter' => in_array($text('filter'), $filters, true) ? $text('filter') : '',
            'search' => mb_substr($text('search'), 0, 100),
            'sort' => in_array($text('sort'), $sorts, true) ? $text('sort') : '',
            'direction' => $text('direction') === 'desc' ? 'desc' : 'asc',
        ];
    }

    protected function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    /**
     * Also finds it by its customer, for the staff.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $columns
     */
    protected function searchWithCustomer(Builder $query, array $columns, string $search): void
    {
        if ($search === '') {
            return;
        }
        $like = $this->like($search);
        $query->where(fn (Builder $query) => $query->whereAny($columns, 'like', $like)
            ->orWhereHas('user', fn (Builder $query) => $query->whereAny(['name', 'email'], 'like', $like)));
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>|Relation<TModel, *, *>  $query
     * @param  array{sort: string, direction: 'asc'|'desc', ...}  $list
     */
    protected function sortList(Builder|Relation $query, array $list): void
    {
        if ($list['sort'] !== '') {
            $query->orderBy($list['sort'], $list['direction']);
        }
        $query->latest('id');
    }
}
