<script setup lang="ts">
import { countryName, formatDate, formatMoney } from '@/lib/format';
import type { InvoiceDetails } from '@/types/billing';

defineProps<{ invoice: InvoiceDetails }>();
</script>

<template>
    <div class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6">
        <div class="grid gap-6 sm:grid-cols-3">
            <div>
                <p class="text-muted-foreground">From</p>
                <p class="font-medium">{{ invoice.seller.name }}</p>
                <p class="whitespace-pre-line">{{ invoice.seller.address }}</p>
                <p v-if="invoice.seller.tax_number">
                    Tax number: {{ invoice.seller.tax_number }}
                </p>
            </div>
            <div class="min-w-0 break-words">
                <p class="text-muted-foreground">To</p>
                <p class="font-medium">
                    {{ invoice.client.company || invoice.client.name }}
                </p>
                <p v-if="invoice.client.company">{{ invoice.client.name }}</p>
                <p>{{ invoice.client.address }}</p>
                <p>
                    {{
                        [
                            invoice.client.city,
                            invoice.client.state,
                            invoice.client.postcode,
                        ]
                            .filter(Boolean)
                            .join(', ')
                    }}
                </p>
                <p>{{ countryName(invoice.client.country) }}</p>
                <p v-if="invoice.client.tax_number">
                    Tax number: {{ invoice.client.tax_number }}
                </p>
            </div>
            <dl class="grid h-fit grid-cols-2 gap-x-4 gap-y-1">
                <dt class="text-muted-foreground">Date</dt>
                <dd>{{ formatDate(invoice.created_at) }}</dd>
                <template v-if="invoice.paid_at">
                    <dt class="text-muted-foreground">Paid</dt>
                    <dd>{{ formatDate(invoice.paid_at) }}</dd>
                </template>
                <template v-else>
                    <dt class="text-muted-foreground">Due</dt>
                    <dd>{{ formatDate(invoice.due_at) }}</dd>
                </template>
            </dl>
        </div>

        <table class="mt-6 w-full">
            <thead class="border-b text-left text-muted-foreground">
                <tr>
                    <th class="py-2 font-medium">Description</th>
                    <th class="py-2 text-right font-medium">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="item in invoice.items"
                    :key="item.id"
                    class="border-b"
                >
                    <td class="py-2">{{ item.description }}</td>
                    <td class="py-2 text-right">
                        {{ formatMoney(item.amount, invoice.currency) }}
                    </td>
                </tr>
            </tbody>
        </table>

        <dl class="mt-4 ml-auto grid max-w-xs grid-cols-2 gap-y-1 text-right">
            <template v-if="invoice.discount">
                <dt class="text-left">Discount</dt>
                <dd>-{{ formatMoney(invoice.discount, invoice.currency) }}</dd>
            </template>
            <template v-if="invoice.tax_rate">
                <dt class="text-left">
                    {{ invoice.tax_name }} ({{ invoice.tax_rate / 100 }}%)
                </dt>
                <dd>{{ formatMoney(invoice.tax, invoice.currency) }}</dd>
            </template>
            <dt class="text-left font-semibold">Total</dt>
            <dd class="font-semibold">
                {{ formatMoney(invoice.total, invoice.currency) }}
            </dd>
            <template
                v-if="invoice.balance && invoice.balance !== invoice.total"
            >
                <dt class="text-left">Still to pay</dt>
                <dd>{{ formatMoney(invoice.balance, invoice.currency) }}</dd>
            </template>
        </dl>
    </div>
</template>
