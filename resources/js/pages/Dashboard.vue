<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ChevronRight,
    Clock,
    Globe,
    ReceiptText,
    Server,
    Wallet,
    Wrench,
} from '@lucide/vue';
import { computed } from 'vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { dashboard, home } from '@/routes';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as adminServers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { index as allInvoices, show as showInvoice } from '@/routes/invoices';
import { index as allServices, show as showService } from '@/routes/services';
import type { InvoiceRow } from '@/types/billing';
import type { ServiceRow } from '@/types/service';

const props = defineProps<{
    unpaid_count: number;
    invoices: (InvoiceRow & { balance: number; in_review: boolean })[];
    services: ServiceRow[];
    /** Only for admins. */
    staff: {
        review: number;
        attention: number;
        overdue: number;
        servers: number;
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();

const summary = computed(() => {
    if (props.unpaid_count) {
        return props.unpaid_count === 1
            ? 'You have 1 unpaid invoice.'
            : `You have ${props.unpaid_count} unpaid invoices.`;
    }

    return props.services.length
        ? 'You have nothing to pay right now.'
        : `Welcome to ${page.props.name}.`;
});

// One main button: the invoice to pay first.
const payFirst = computed(
    () => props.invoices.find((invoice) => !invoice.in_review)?.id,
);

const isOverdue = (invoice: InvoiceRow) =>
    invoice.due_at !== null && new Date(invoice.due_at) < new Date();

const staffTiles = computed(() =>
    props.staff
        ? [
              {
                  label: 'Payments to check',
                  count: props.staff.review,
                  icon: Wallet,
                  href: adminInvoices({ query: { filter: 'review' } }),
              },
              {
                  label: 'Hosting that needs attention',
                  count: props.staff.attention,
                  icon: Wrench,
                  href: adminServices({ query: { filter: 'attention' } }),
              },
              {
                  label: 'Overdue invoices',
                  count: props.staff.overdue,
                  icon: Clock,
                  href: adminInvoices({ query: { filter: 'overdue' } }),
              },
              {
                  label: 'Servers with a problem',
                  count: props.staff.servers,
                  icon: Server,
                  href: adminServers(),
              },
          ]
        : [],
);
</script>

<template>
    <Head title="Dashboard" />

    <div class="mx-auto w-full max-w-5xl space-y-8 px-4 py-8">
        <header>
            <h1
                class="text-2xl font-semibold tracking-tight break-words sm:text-3xl"
            >
                Hello, {{ page.props.auth.user.name }}
            </h1>
            <p class="mt-1 text-muted-foreground">{{ summary }}</p>
        </header>

        <section v-if="staff" aria-labelledby="staff-title">
            <h2 id="staff-title" class="mb-3 font-medium">For the staff</h2>
            <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <li v-for="tile in staffTiles" :key="tile.label">
                    <Link
                        :href="tile.href"
                        class="flex h-full flex-col gap-3 rounded-xl border bg-card p-4 shadow-xs transition-colors outline-none hover:bg-muted/50 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        <span class="flex items-center justify-between">
                            <span
                                class="flex size-9 items-center justify-center rounded-lg"
                                :class="
                                    tile.count
                                        ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                <component
                                    :is="tile.icon"
                                    class="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                class="text-2xl font-semibold tabular-nums"
                                :class="{
                                    'text-muted-foreground': !tile.count,
                                }"
                                >{{ tile.count }}</span
                            >
                        </span>
                        <span class="text-sm text-muted-foreground">{{
                            tile.label
                        }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section
            v-if="invoices.length"
            aria-labelledby="invoices-title"
            class="overflow-hidden rounded-xl border bg-card shadow-xs"
        >
            <div
                class="flex items-center justify-between gap-4 border-b px-4 py-3 sm:px-6"
            >
                <h2 id="invoices-title" class="font-medium">To pay</h2>
                <Button variant="ghost" size="sm" as-child>
                    <Link :href="allInvoices()">All invoices</Link>
                </Button>
            </div>
            <ul class="divide-y">
                <li
                    v-for="invoice in invoices"
                    :key="invoice.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-4 sm:px-6"
                    :class="{
                        'bg-red-500/5': isOverdue(invoice),
                    }"
                >
                    <span
                        class="hidden size-10 shrink-0 items-center justify-center rounded-lg sm:flex"
                        :class="
                            isOverdue(invoice)
                                ? 'bg-red-500/10 text-red-700 dark:text-red-300'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <ReceiptText class="size-5" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1 basis-40">
                        <p class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="showInvoice(invoice.id)"
                                class="font-medium break-all underline-offset-4 hover:underline"
                                >{{ invoice.number }}</Link
                            >
                            <InvoiceStatusBadge
                                v-if="isOverdue(invoice)"
                                :invoice="invoice"
                            />
                        </p>
                        <p
                            v-if="invoice.due_at"
                            class="mt-0.5 text-sm text-muted-foreground"
                        >
                            {{ isOverdue(invoice) ? 'Was due' : 'Due' }}
                            {{ formatDate(invoice.due_at) }}
                        </p>
                    </div>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatMoney(invoice.balance, invoice.currency) }}
                    </p>
                    <p
                        v-if="invoice.in_review"
                        class="w-full text-sm text-muted-foreground sm:w-auto"
                    >
                        We are checking your payment
                    </p>
                    <Button
                        v-else
                        class="w-full sm:w-24"
                        :variant="
                            invoice.id === payFirst ? 'default' : 'outline'
                        "
                        as-child
                    >
                        <Link
                            :href="showInvoice(invoice.id)"
                            :aria-label="`Pay invoice ${invoice.number}`"
                            >Pay</Link
                        >
                    </Button>
                </li>
            </ul>
            <p
                v-if="unpaid_count > invoices.length"
                class="border-t px-4 py-3 text-sm text-muted-foreground sm:px-6"
            >
                {{ unpaid_count - invoices.length }} more under All invoices.
            </p>
        </section>

        <section
            v-if="services.length"
            aria-labelledby="services-title"
            class="overflow-hidden rounded-xl border bg-card shadow-xs"
        >
            <div
                class="flex items-center justify-between gap-4 border-b px-4 py-3 sm:px-6"
            >
                <h2 id="services-title" class="font-medium">Your hosting</h2>
                <Button variant="ghost" size="sm" as-child>
                    <Link :href="allServices()">All hosting</Link>
                </Button>
            </div>
            <ul class="divide-y">
                <li v-for="service in services" :key="service.id">
                    <Link
                        :href="showService(service.id)"
                        class="group flex items-center gap-4 px-4 py-4 transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-6"
                    >
                        <span
                            class="hidden size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 sm:flex"
                        >
                            <Globe class="size-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span
                                class="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <span class="min-w-0 font-medium break-words">{{
                                    service.plan_name
                                }}</span>
                                <ServiceStatusBadge
                                    :status="service.status"
                                    for-customer
                                />
                            </span>
                            <span
                                class="mt-1 block text-sm text-muted-foreground tabular-nums"
                            >
                                {{
                                    formatMoney(
                                        service.amount,
                                        service.currency,
                                    )
                                }},
                                {{ cycleLabels[service.cycle].toLowerCase() }}
                                <template v-if="service.next_due_at">
                                    · next payment
                                    {{ formatDate(service.next_due_at) }}
                                </template>
                            </span>
                        </span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </section>

        <section
            v-else-if="!staff || invoices.length"
            class="flex flex-col items-center rounded-xl border bg-card px-6 py-12 text-center shadow-xs"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10"
            >
                <Globe class="size-6" aria-hidden="true" />
            </span>
            <template v-if="invoices.length">
                <h2 class="mt-4 text-lg font-medium">
                    Your hosting will be here
                </h2>
                <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                    We set it up as soon as your order is paid.
                </p>
            </template>
            <template v-else>
                <h2 class="mt-4 text-lg font-medium">
                    Get hosting for your website
                </h2>
                <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                    Choose a plan that fits. After you pay, you will find your
                    hosting here.
                </p>
                <Button size="lg" class="mt-6" as-child>
                    <Link :href="home()"
                        >See the plans <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
            </template>
        </section>
    </div>
</template>
