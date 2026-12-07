import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref } from 'vue';
import type { Ref } from 'vue';

/** As App\Concerns\ReadsListQuery gives it; empty when not asked for. */
export type ListQuery = {
    filter: string;
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
};

export type UseListQueryReturn = {
    isLoading: Readonly<Ref<boolean>>;
    change: (changes: Partial<ListQuery>) => void;
    type: (search: string) => void;
    sortBy: (column: string) => void;
};

/** Changes a list in place, and keeps the choice in the address. */
export function useListQuery(
    url: string,
    current: () => ListQuery,
): UseListQueryReturn {
    const isLoading = ref(false);
    // What was asked last, also while the answer is still on its way.
    let wanted: ListQuery | null = null;

    function change(changes: Partial<ListQuery>): void {
        const next = { ...(wanted ?? current()), ...changes };
        wanted = next;
        router.get(
            url,
            {
                filter: next.filter || undefined,
                search: next.search || undefined,
                sort: next.sort || undefined,
                direction: next.sort ? next.direction : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => (isLoading.value = true),
                onFinish: () => {
                    if (wanted === next) {
                        wanted = null;
                        isLoading.value = false;
                    }
                },
            },
        );
    }

    const type = useDebounceFn((search: string) => change({ search }), 300);

    function sortBy(column: string): void {
        const { sort, direction } = wanted ?? current();
        change({
            sort: column,
            direction: sort === column && direction === 'asc' ? 'desc' : 'asc',
        });
    }

    return { isLoading, change, type, sortBy };
}

/** A click anywhere in a row opens it, but not on a button or link in it. */
export function openRow(event: MouseEvent, url: string): void {
    const target = event.target as HTMLElement;

    if (
        !target.closest('a, button, form') &&
        !window.getSelection()?.toString()
    ) {
        router.visit(url);
    }
}
