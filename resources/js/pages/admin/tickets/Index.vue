<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import TicketStatusBadge from '@/components/TicketStatusBadge.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDateTime } from '@/lib/format';
import { index, show } from '@/routes/admin/tickets';
import type { Paginated } from '@/types/billing';
import type { TicketRow } from '@/types/ticket';

const props = defineProps<{
    tickets: Paginated<
        TicketRow & {
            customer: { name: string; email: string };
            assignee: string | null;
        }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All tickets', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'open', label: 'Needs an answer' },
    { value: 'mine', label: 'Mine' },
    { value: 'answered', label: 'Answered' },
    { value: 'closed', label: 'Closed' },
];
</script>

<template>
    <Head title="All tickets" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All tickets"
            description="Questions of your customers; who waits the longest comes first"
        />

        <p
            v-if="!counts['']"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No tickets yet.
        </p>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Subject, name or email"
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
                            <th class="p-3 font-medium">Subject</th>
                            <th class="hidden p-3 font-medium md:table-cell">
                                Customer
                            </th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="hidden p-3 font-medium lg:table-cell">
                                Assigned to
                            </th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="last_reply_at"
                                :list="list"
                                @sort="sortBy"
                                >Last message</SortHeader
                            >
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="ticket in tickets.data"
                            :key="ticket.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(ticket.id))"
                        >
                            <td class="p-3 wrap-anywhere">
                                <Link
                                    :href="show(ticket.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ ticket.subject }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    #{{ ticket.id }}
                                </div>
                            </td>
                            <td class="hidden p-3 wrap-anywhere md:table-cell">
                                {{ ticket.customer.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ ticket.customer.email }}
                                </div>
                            </td>
                            <td class="p-3">
                                <TicketStatusBadge :status="ticket.status" />
                            </td>
                            <td class="hidden p-3 lg:table-cell">
                                {{ ticket.assignee ?? '–' }}
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap sm:table-cell"
                            >
                                {{ formatDateTime(ticket.last_reply_at) }}
                            </td>
                        </tr>
                        <tr v-if="!tickets.data.length">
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
        <PageLinks :page="tickets" />
    </div>
</template>
