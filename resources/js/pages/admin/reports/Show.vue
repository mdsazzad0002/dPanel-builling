<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import MonthBars from '@/components/admin/MonthBars.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import { exportMethod, show } from '@/routes/admin/reports';

defineProps<{
    year: number;
    years: number[];
    income: {
        currency: string;
        total: number;
        refunded: number;
        months: number[];
    }[];
    taxes: {
        currency: string;
        name: string;
        rate: number;
        net: number;
        tax: number;
    }[];
    /** By currency. */
    recurring: Record<string, number>;
    new: { customers: number; services: number; active: number };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Income', href: show() }] },
});

const monthName = (month: number) =>
    new Date(2024, month, 1).toLocaleDateString('en', { month: 'long' });
const changeYear = (event: Event) =>
    router.get(show.url(), {
        year: (event.target as HTMLSelectElement).value,
    });
const card = 'rounded-2xl border bg-card p-4 shadow-sm sm:p-6';
</script>

<template>
    <Head title="Income" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            title="Income"
            description="What was received, less what was refunded, with tax. Credit that customers used is not counted again."
        >
            <select
                aria-label="Year"
                class="h-9 rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30"
                :value="year"
                @change="changeYear"
            >
                <option v-for="item in years" :key="item">{{ item }}</option>
            </select>
            <Button variant="outline" as-child
                ><a :href="exportMethod.url({ query: { year } })"
                    ><Download aria-hidden="true" /> CSV of all payments</a
                ></Button
            >
        </PageHeader>

        <dl class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <div
                v-for="item in [
                    {
                        label: 'Active hosting brings each month',
                        value:
                            Object.entries(recurring)
                                .map(([code, amount]) =>
                                    formatMoney(amount, code),
                                )
                                .join(', ') || '–',
                    },
                    { label: 'Active hosting now', value: $props.new.active },
                    {
                        label: `New customers in ${year}`,
                        value: $props.new.customers,
                    },
                    {
                        label: `New hosting in ${year}`,
                        value: $props.new.services,
                    },
                ]"
                :key="item.label"
                :class="card"
            >
                <dt class="text-sm text-muted-foreground">{{ item.label }}</dt>
                <dd class="mt-1 text-xl font-semibold wrap-anywhere">
                    {{ item.value }}
                </dd>
            </div>
        </dl>

        <p
            v-if="!income.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No payments in {{ year }}.
        </p>
        <section v-for="item in income" :key="item.currency" :class="card">
            <h2 class="font-medium">
                {{ item.currency }}:
                {{ formatMoney(item.total, item.currency) }} in {{ year }}
            </h2>
            <p v-if="item.refunded" class="text-sm text-muted-foreground">
                {{ formatMoney(item.refunded, item.currency) }} was refunded.
            </p>
            <div
                class="mt-4 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_16rem]"
            >
                <MonthBars :months="item.months" :currency="item.currency" />
                <table class="w-full text-sm">
                    <thead class="sr-only">
                        <tr>
                            <th>Month</th>
                            <th>Income</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(amount, month) in item.months"
                            :key="month"
                            class="border-b last:border-0"
                            :class="{ 'text-muted-foreground': !amount }"
                        >
                            <td class="py-0.5">{{ monthName(month) }}</td>
                            <td class="py-0.5 text-right tabular-nums">
                                {{ formatMoney(amount, item.currency) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="taxes.length" :class="card">
            <h2 class="font-medium">Tax on paid invoices</h2>
            <p class="mb-3 text-sm text-muted-foreground">
                By the day an invoice was paid. Invoices that were refunded in
                full are left out; part refunds are not taken off.
            </p>
            <table class="w-full text-left text-sm">
                <thead class="border-b text-muted-foreground">
                    <tr>
                        <th class="py-2 font-medium">Tax</th>
                        <th class="py-2 text-right font-medium">Without tax</th>
                        <th class="py-2 text-right font-medium">Tax</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="tax in taxes"
                        :key="`${tax.currency}-${tax.name}-${tax.rate}`"
                        class="border-b last:border-0"
                    >
                        <td class="py-2">
                            {{ tax.name }} {{ tax.rate / 100 }}%,
                            {{ tax.currency }}
                        </td>
                        <td class="py-2 text-right tabular-nums">
                            {{ formatMoney(tax.net, tax.currency) }}
                        </td>
                        <td class="py-2 text-right tabular-nums">
                            {{ formatMoney(tax.tax, tax.currency) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
