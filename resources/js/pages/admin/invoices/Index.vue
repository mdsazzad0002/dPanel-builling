<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDate, formatMoney } from '@/lib/format';
import { index, pdf, show } from '@/routes/admin/invoices';
import type { InvoiceRow, Paginated } from '@/types/billing';

const props = defineProps<{
    invoices: Paginated<
        InvoiceRow & {
            customer: { name: string; email: string };
            in_review: boolean;
        }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All invoices', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'review', label: 'Payment to check' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
    { value: 'refunded', label: 'Refunded' },
    { value: 'cancelled', label: 'Cancelled' },
];
</script>

<template>
    <Head title="All invoices" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All invoices"
            description="Every customer's orders and payments"
        />

        <p
            v-if="!counts['']"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No invoices here.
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
                placeholder="Number, name or email"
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
                            <SortHeader
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Invoice</SortHeader
                            >
                            <th class="hidden p-3 font-medium md:table-cell">
                                Customer
                            </th>
                            <th class="p-3 font-medium">Status</th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="due_at"
                                :list="list"
                                @sort="sortBy"
                                >Due</SortHeader
                            >
                            <th class="p-3 text-right font-medium">Total</th>
                            <th class="p-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in invoices.data"
                            :key="invoice.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(invoice.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(invoice.id)"
                                    class="font-medium whitespace-nowrap underline-offset-4 hover:underline"
                                    >{{ invoice.number }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ formatDate(invoice.created_at) }}
                                </div>
                                <div
                                    class="mt-1 text-xs wrap-anywhere text-muted-foreground md:hidden"
                                >
                                    {{ invoice.customer.name }}
                                </div>
                            </td>
                            <td class="hidden p-3 wrap-anywhere md:table-cell">
                                {{ invoice.customer.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ invoice.customer.email }}
                                </div>
                            </td>
                            <td class="p-3">
                                <InvoiceStatusBadge :invoice="invoice" />
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap sm:table-cell"
                            >
                                {{ formatDate(invoice.due_at) }}
                            </td>
                            <td class="p-3 text-right">
                                {{
                                    formatMoney(invoice.total, invoice.currency)
                                }}
                            </td>
                            <td class="p-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        v-if="invoice.in_review"
                                        size="sm"
                                        as-child
                                        ><Link
                                            :href="show(invoice.id)"
                                            :aria-label="`Check the payment of ${invoice.number}`"
                                            >Check payment</Link
                                        ></Button
                                    >
                                    <Button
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
