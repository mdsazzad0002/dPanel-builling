<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRightLeft, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import TransferStatusBadge from '@/components/TransferStatusBadge.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDateTime } from '@/lib/format';
import { show } from '@/routes/admin/services';
import { index } from '@/routes/admin/transfers';
import type { Paginated } from '@/types/billing';
import type { TransferRow } from '@/types/transfer';

const props = defineProps<{
    transfers: Paginated<
        TransferRow & {
            service: { id: number; plan_name: string };
            customer: { name: string; email: string };
        }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Transfers', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'attention', label: 'Needs attention' },
    { value: 'running', label: 'Copying' },
    { value: 'review', label: 'To confirm' },
    { value: 'failed', label: 'Stopped' },
    { value: 'completed', label: 'Moved' },
    { value: 'cancelled', label: 'Cancelled' },
];

const progress = (transfer: TransferRow): string => {
    if (transfer.sites === null) {
        return '–';
    }

    const done = transfer.sites.filter((site) => site.status === 'done');

    return `${done.length} of ${transfer.sites.length}`;
};
</script>

<template>
    <Head title="Transfers" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Transfers"
            description="Hosting that moves from one server to another"
        />

        <div
            v-if="!counts['']"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center"
        >
            <span
                class="mb-4 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <ArrowRightLeft class="size-5" aria-hidden="true" />
            </span>
            <p class="font-medium">No transfers yet</p>
            <p class="mt-1 max-w-md text-sm text-muted-foreground">
                Open a customer's hosting and choose Move to server. To move
                everything on a server, open that server and choose Revoke.
            </p>
        </div>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Name, email or domain"
                :is-loading="isLoading"
                @filter="change({ filter: $event })"
                @search="type"
            />
            <div
                class="overflow-x-auto transition-opacity"
                :class="{ 'opacity-60': isLoading }"
                :aria-busy="isLoading"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Hosting</th>
                            <th class="p-3 font-medium">Servers</th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="hidden p-3 font-medium md:table-cell">
                                Websites copied
                            </th>
                            <SortHeader
                                class="hidden lg:table-cell"
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Started</SortHeader
                            >
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="transfer in transfers.data"
                            :key="transfer.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="
                                openRow($event, show.url(transfer.service.id))
                            "
                        >
                            <td class="p-3 wrap-anywhere">
                                <Link
                                    :href="show(transfer.service.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ transfer.service.plan_name }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ transfer.customer.name }},
                                    {{ transfer.customer.email }}
                                </div>
                            </td>
                            <td class="p-3 wrap-anywhere">
                                {{ transfer.from ?? 'Removed' }} to
                                {{ transfer.to ?? 'removed' }}
                            </td>
                            <td class="p-3">
                                <TransferStatusBadge
                                    :status="transfer.status"
                                />
                                <div
                                    v-if="transfer.to_close"
                                    class="mt-1.5 flex items-center gap-1 text-xs text-red-700 dark:text-red-300"
                                >
                                    <TriangleAlert
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Account on {{ transfer.to_close }} still
                                    open
                                </div>
                            </td>
                            <td class="hidden p-3 tabular-nums md:table-cell">
                                {{ progress(transfer) }}
                            </td>
                            <td class="hidden p-3 lg:table-cell">
                                {{ formatDateTime(transfer.created_at) }}
                            </td>
                        </tr>
                        <tr v-if="!transfers.data.length">
                            <td
                                colspan="5"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="transfers" />
    </div>
</template>
