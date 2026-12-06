<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import PageLinks from '@/components/PageLinks.vue';
import { formatDate, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/invoices';
import type { InvoiceRow, Paginated } from '@/types/billing';

defineProps<{ invoices: Paginated<InvoiceRow> }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Invoices', href: index() }] },
});
</script>

<template>
    <Head title="Invoices" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading title="Invoices" description="What you ordered and paid" />

        <p
            v-if="!invoices.data.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No invoices yet.
        </p>
        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/50 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Invoice</th>
                        <th class="p-3 font-medium">Status</th>
                        <th class="p-3 font-medium">Date</th>
                        <th class="p-3 font-medium">Due</th>
                        <th class="p-3 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="invoice in invoices.data"
                        :key="invoice.id"
                        class="border-b last:border-0"
                    >
                        <td class="p-3">
                            <Link
                                :href="show(invoice.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ invoice.number }}</Link
                            >
                        </td>
                        <td class="p-3">
                            <InvoiceStatusBadge :invoice="invoice" />
                        </td>
                        <td class="p-3">
                            {{ formatDate(invoice.created_at) }}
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
