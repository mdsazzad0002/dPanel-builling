<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { index, pdf, show } from '@/routes/invoices';
import type { InvoiceRow, Paginated } from '@/types/billing';

const props = defineProps<{
    invoices: Paginated<InvoiceRow>;
    /** By currency. */
    credit: Record<string, number>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Invoices', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
    { value: 'refunded', label: 'Refunded' },
    { value: 'cancelled', label: 'Cancelled' },
];
</script>

<template>
    <Head title="Invoices" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading title="Invoices" description="What you ordered and paid" />
            <p
                v-if="Object.keys(credit).length"
                class="rounded-xl border bg-card px-4 py-2 text-sm shadow-sm"
            >
                Your credit:
                <strong class="tabular-nums">{{
                    Object.entries(credit)
                        .map(([code, amount]) => formatMoney(amount, code))
                        .join(', ')
                }}</strong>
            </p>
        </div>

        <p
            v-if="!counts['']"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No invoices yet.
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
                placeholder="Number, plan or domain"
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
                            <th class="p-3 font-medium">Invoice</th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Date</SortHeader
                            >
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="due_at"
                                :list="list"
                                @sort="sortBy"
                                >Due</SortHeader
                            >
                            <th class="p-3 text-right font-medium">Total</th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="p-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in invoices.data"
                            :key="invoice.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(invoice.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(invoice.id)"
                                    class="font-medium whitespace-nowrap underline-offset-4 hover:underline"
                                    >{{ invoice.number }}</Link
                                >
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap tabular-nums sm:table-cell"
                            >
                                {{ formatDate(invoice.created_at) }}
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap tabular-nums sm:table-cell"
                            >
                                {{ formatDate(invoice.due_at) }}
                            </td>
                            <td
                                class="p-3 text-right font-medium whitespace-nowrap tabular-nums"
                            >
                                {{
                                    formatMoney(invoice.total, invoice.currency)
                                }}
                            </td>
                            <td class="p-3">
                                <InvoiceStatusBadge :invoice="invoice" />
                            </td>
                            <td class="p-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        v-if="invoice.status === 'unpaid'"
                                        size="sm"
                                        as-child
                                        ><Link
                                            :href="show(invoice.id)"
                                            :aria-label="`Pay invoice ${invoice.number}`"
                                            >Pay</Link
                                        ></Button
                                    ><Button
                                        size="icon"
                                        variant="ghost"
                                        class="hidden size-8 sm:inline-flex"
                                        as-child
                                        ><a
                                            :href="pdf.url(invoice.id)"
                                            :aria-label="`Download invoice ${invoice.number}`"
                                            ><Download aria-hidden="true" /></a
                                    ></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!invoices.data.length">
                            <td
                                colspan="6"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="invoices" />
    </div>
</template>
