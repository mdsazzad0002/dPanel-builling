<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/admin/invoices';
import type { InvoiceRow, Paginated } from '@/types/billing';

defineProps<{
    invoices: Paginated<
        InvoiceRow & { customer: { name: string; email: string } }
    >;
    filter: string;
    filters: string[];
    search: string;
    review_count: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All invoices', href: index() }] },
});

const labels: Record<string, string> = {
    '': 'All',
    review: 'Payment to check',
    unpaid: 'Unpaid',
    overdue: 'Overdue',
    paid: 'Paid',
    cancelled: 'Cancelled',
};
</script>

<template>
    <Head title="All invoices" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All invoices"
            description="Every customer's orders and payments"
        />

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1" role="group" aria-label="Filter">
                <Button
                    v-for="item in ['', ...filters]"
                    :key="item"
                    size="sm"
                    :variant="item === filter ? 'default' : 'ghost'"
                    as-child
                >
                    <Link
                        :href="
                            index({
                                query: {
                                    filter: item || undefined,
                                    search: search || undefined,
                                },
                            })
                        "
                        >{{ labels[item]
                        }}<template v-if="item === 'review' && review_count">
                            ({{ review_count }})</template
                        ></Link
                    >
                </Button>
            </div>
            <Form v-bind="index.form()" class="flex gap-2">
                <input
                    v-if="filter"
                    type="hidden"
                    name="filter"
                    :value="filter"
                />
                <Input
                    name="search"
                    type="search"
                    :default-value="search"
                    placeholder="Number, name or email"
                    aria-label="Search invoices"
                />
                <Button type="submit" variant="outline">Search</Button>
            </Form>
        </div>

        <p
            v-if="!invoices.data.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No invoices here.
        </p>
        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/50 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Invoice</th>
                        <th class="p-3 font-medium">Customer</th>
                        <th class="p-3 font-medium">Status</th>
                        <th class="p-3 font-medium">Due</th>
                        <th class="p-3 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="invoice in invoices.data"
                        :key="invoice.id"
                        class="border-b align-top last:border-0"
                    >
                        <td class="p-3">
                            <Link
                                :href="show(invoice.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ invoice.number }}</Link
                            >
                            <div class="text-xs text-muted-foreground">
                                {{ formatDate(invoice.created_at) }}
                            </div>
                        </td>
                        <td class="p-3">
                            {{ invoice.customer.name }}
                            <div class="text-xs text-muted-foreground">
                                {{ invoice.customer.email }}
                            </div>
                        </td>
                        <td class="p-3">
                            <InvoiceStatusBadge :invoice="invoice" />
                        </td>
                        <td class="p-3">{{ formatDate(invoice.due_at) }}</td>
                        <td class="p-3 text-right">
                            {{ formatMoney(invoice.total, invoice.currency) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <PageLinks :page="invoices" />
    </div>
</template>
