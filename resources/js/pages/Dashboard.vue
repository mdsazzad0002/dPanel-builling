<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Ban,
    ChevronRight,
    Clock,
    ClockAlert,
    Globe,
    Pencil,
    ReceiptText,
    Search,
    ShoppingCart,
    Server,
    Wallet,
    Wrench,
} from '@lucide/vue';
import { computed } from 'vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServiceActions from '@/components/ServiceActions.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    countryName,
    cycleLabels,
    formatDate,
    formatMoney,
} from '@/lib/format';
import { dashboard, home } from '@/routes';
import { index as adminDomains } from '@/routes/admin/domains';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as adminServers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import {
    index as allDomains,
    search as findDomain,
    show as showDomain,
} from '@/routes/domains';
import { index as allInvoices, show as showInvoice } from '@/routes/invoices';
import { edit as editProfile } from '@/routes/profile';
import { index as allServices, show as showService } from '@/routes/services';
import type { InvoiceRow } from '@/types/billing';
import type { DomainRow } from '@/types/domain';
import type { CustomerServiceRow } from '@/types/service';

const props = defineProps<{
    unpaid_count: number;
    counts: { services: number; domains: number; ending: number };
    profile: Record<string, string | null> | null;
    sells_domains: boolean;
    invoices: (InvoiceRow & { balance: number; in_review: boolean })[];
    services: CustomerServiceRow[];
    domains: DomainRow[];
    /** Only for admins. */
    staff: {
        review: number;
        attention: number;
        terminate: number;
        domains: number;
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

const hour = new Date().getHours();
const greeting =
    hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';

const summary = computed(() => {
    if (props.unpaid_count) {
        return props.unpaid_count === 1
            ? 'You have 1 unpaid invoice.'
            : `You have ${props.unpaid_count} unpaid invoices.`;
    }

    return props.services.length || props.domains.length
        ? 'You have nothing to pay right now.'
        : `Welcome to ${page.props.name}.`;
});

const showsEmpty = computed(
    () =>
        !props.services.length &&
        (props.invoices.length ? !props.domains.length : !props.staff),
);

// One main button: the invoice to pay first.
const payFirst = computed(
    () => props.invoices.find((invoice) => !invoice.in_review)?.id,
);

const isOverdue = (invoice: InvoiceRow) =>
    invoice.due_at !== null && new Date(invoice.due_at) < new Date();

const tiles = computed(() => [
    {
        label: 'Hosting',
        count: props.counts.services,
        icon: Server,
        href: allServices(),
        tone: 'bg-sky-600',
        text: 'text-sky-700 dark:text-sky-300',
    },
    {
        label: 'Domains',
        count: props.counts.domains,
        icon: Globe,
        href: allDomains(),
        tone: 'bg-emerald-600',
        text: 'text-emerald-700 dark:text-emerald-300',
    },
    {
        label: 'Unpaid invoices',
        count: props.unpaid_count,
        icon: ReceiptText,
        href: allInvoices({
            query: { filter: props.unpaid_count ? 'unpaid' : undefined },
        }),
        tone: 'bg-red-600',
        text: 'text-red-700 dark:text-red-300',
    },
    {
        label: 'Domains ending soon',
        count: props.counts.ending,
        icon: ClockAlert,
        href: allDomains({ query: { sort: 'expires_at' } }),
        tone: 'bg-amber-500',
        text: 'text-amber-800 dark:text-amber-300',
    },
]);

const address = computed(() =>
    [
        props.profile?.company,
        props.profile?.address,
        [props.profile?.city, props.profile?.postcode]
            .filter(Boolean)
            .join(' '),
        props.profile?.country ? countryName(props.profile.country) : '',
        props.profile?.phone,
    ].filter(Boolean),
);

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
                  label: 'Hosting to terminate',
                  count: props.staff.terminate,
                  icon: Ban,
                  href: adminServices({ query: { filter: 'terminate' } }),
              },
              {
                  label: 'Domains to do',
                  count: props.staff.domains,
                  icon: Globe,
                  href: adminDomains({ query: { filter: 'attention' } }),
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

    <div
        class="mx-auto w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8"
        :class="staff ? 'max-w-5xl' : 'max-w-7xl'"
    >
        <header
            v-if="staff"
            class="relative isolate overflow-hidden rounded-3xl border bg-card px-6 py-8 shadow-sm sm:px-8 sm:py-10"
        >
            <div class="bg-glow absolute inset-0 -z-10" aria-hidden="true" />
            <div class="bg-grid absolute inset-0 -z-10" aria-hidden="true" />
            <p class="text-sm font-medium text-muted-foreground">
                {{ greeting }}
            </p>
            <h1
                class="mt-1 text-3xl font-extrabold tracking-tight break-words sm:text-4xl"
            >
                {{ page.props.auth.user.name }}
            </h1>
            <p class="mt-2 text-muted-foreground">{{ summary }}</p>
        </header>

        <template v-else>
            <header>
                <h1 class="text-2xl font-bold tracking-tight break-words">
                    {{ greeting }}, {{ page.props.auth.user.name }}
                </h1>
                <p class="mt-1 text-muted-foreground">{{ summary }}</p>
            </header>

            <ul class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <li v-for="tile in tiles" :key="tile.label">
                    <Link
                        :href="tile.href"
                        class="group relative flex h-full items-start justify-between gap-2 overflow-hidden rounded-2xl border bg-card p-4 pb-5 shadow-sm transition duration-200 outline-none hover:-translate-y-0.5 hover:shadow-md focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:p-5 sm:pb-6"
                    >
                        <span>
                            <span
                                class="block text-3xl font-bold tracking-tight tabular-nums sm:text-4xl"
                                >{{ tile.count }}</span
                            >
                            <span
                                class="mt-1 block text-sm text-muted-foreground"
                                >{{ tile.label }}</span
                            >
                        </span>
                        <component
                            :is="tile.icon"
                            class="size-7 shrink-0 opacity-70 transition group-hover:scale-110 group-hover:opacity-100 sm:size-8"
                            :class="tile.text"
                            aria-hidden="true"
                        />
                        <span
                            class="absolute inset-x-0 bottom-0 h-1"
                            :class="tile.tone"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </template>

        <p
            v-if="page.props.errors.service"
            role="alert"
            class="rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm"
        >
            {{ page.props.errors.service }}
        </p>

        <section v-if="staff" aria-labelledby="staff-title">
            <h2
                id="staff-title"
                class="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                For the staff
            </h2>
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                <li v-for="tile in staffTiles" :key="tile.label">
                    <Link
                        :href="tile.href"
                        class="flex h-full flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm transition duration-200 outline-none hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        <span class="flex items-center justify-between">
                            <span
                                class="flex size-9 items-center justify-center rounded-xl"
                                :class="
                                    tile.count
                                        ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300'
                                        : 'bg-primary/10 text-primary'
                                "
                            >
                                <component
                                    :is="tile.icon"
                                    class="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                class="text-3xl font-bold tracking-tight tabular-nums"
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

        <div
            :class="
                staff
                    ? ''
                    : 'grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]'
            "
        >
            <div class="min-w-0 space-y-6">
                <section
                    v-if="invoices.length"
                    aria-labelledby="invoices-title"
                    class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <div
                        class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-6"
                    >
                        <h2 id="invoices-title" class="font-semibold">
                            To pay
                        </h2>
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
                                class="hidden size-10 shrink-0 items-center justify-center rounded-xl sm:flex"
                                :class="
                                    isOverdue(invoice)
                                        ? 'bg-red-500/10 text-red-700 dark:text-red-300'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                <ReceiptText
                                    class="size-5"
                                    aria-hidden="true"
                                />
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
                            <p class="text-lg font-bold tabular-nums">
                                {{
                                    formatMoney(
                                        invoice.balance,
                                        invoice.currency,
                                    )
                                }}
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
                                    invoice.id === payFirst
                                        ? 'default'
                                        : 'outline'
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
                        {{ unpaid_count - invoices.length }} more under All
                        invoices.
                    </p>
                </section>

                <section
                    v-if="services.length"
                    aria-labelledby="services-title"
                    class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <div
                        class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-6"
                    >
                        <h2 id="services-title" class="font-semibold">
                            Your hosting
                        </h2>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="allServices()">All hosting</Link>
                        </Button>
                    </div>
                    <ul class="divide-y">
                        <li
                            v-for="service in services"
                            :key="service.id"
                            class="flex items-center gap-2 pr-3 transition-colors hover:bg-muted/50 sm:pr-4"
                        >
                            <Link
                                :href="showService(service.id)"
                                class="flex min-w-0 flex-1 items-center gap-4 px-4 py-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-6"
                            >
                                <span
                                    class="hidden size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary sm:flex"
                                >
                                    <Server class="size-5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="flex flex-wrap items-center gap-x-3 gap-y-1"
                                    >
                                        <span
                                            class="min-w-0 font-medium break-words"
                                            >{{ service.plan_name }}</span
                                        >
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
                                        {{
                                            cycleLabels[
                                                service.cycle
                                            ].toLowerCase()
                                        }}
                                        <template v-if="service.next_due_at">
                                            · next payment
                                            {{
                                                formatDate(service.next_due_at)
                                            }}
                                        </template>
                                    </span>
                                </span>
                            </Link>
                            <ServiceActions :service="service" />
                        </li>
                    </ul>
                </section>

                <section
                    v-if="domains.length"
                    aria-labelledby="domains-title"
                    class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <div
                        class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-6"
                    >
                        <h2 id="domains-title" class="font-semibold">
                            Your domains
                        </h2>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="allDomains()">All domains</Link>
                        </Button>
                    </div>
                    <ul class="divide-y">
                        <li v-for="domain in domains" :key="domain.id">
                            <Link
                                :href="showDomain(domain.id)"
                                class="group flex items-center gap-4 px-4 py-4 transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-6"
                            >
                                <span
                                    class="hidden size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary sm:flex"
                                >
                                    <Globe class="size-5" aria-hidden="true" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="flex flex-wrap items-center gap-x-3 gap-y-1"
                                    >
                                        <span
                                            class="min-w-0 font-medium wrap-anywhere"
                                            >{{ domain.name }}</span
                                        >
                                        <DomainStatusBadge
                                            :status="domain.status"
                                        />
                                    </span>
                                    <span
                                        v-if="domain.expires_at"
                                        class="mt-1 block text-sm text-muted-foreground"
                                    >
                                        {{
                                            domain.status === 'expired'
                                                ? 'Ended'
                                                : 'Ends'
                                        }}
                                        {{ formatDate(domain.expires_at) }}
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
                    v-if="showsEmpty"
                    class="flex flex-col items-center rounded-2xl border bg-card px-6 py-12 text-center shadow-sm"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-primary/70 text-primary-foreground shadow-lg"
                    >
                        <Globe class="size-7" aria-hidden="true" />
                    </span>
                    <template v-if="invoices.length">
                        <h2 class="mt-4 text-lg font-medium">
                            Your order will be here
                        </h2>
                        <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                            We start on it as soon as it is paid.
                        </p>
                    </template>
                    <template v-else>
                        <h2 class="mt-4 text-lg font-medium">
                            Get hosting for your website
                        </h2>
                        <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                            Choose a plan that fits. After you pay, you will
                            find your hosting here.
                        </p>
                        <Button size="lg" class="mt-6" as-child>
                            <Link :href="home()"
                                >See the plans <ArrowRight aria-hidden="true"
                            /></Link>
                        </Button>
                    </template>
                </section>
            </div>

            <aside v-if="!staff" class="space-y-6">
                <section
                    v-if="sells_domains"
                    class="rounded-2xl border bg-card p-5 shadow-sm"
                    aria-labelledby="find-title"
                >
                    <h2 id="find-title" class="font-semibold">Find a domain</h2>
                    <Form
                        v-bind="findDomain.form()"
                        role="search"
                        class="mt-3 flex gap-2"
                        v-slot="{ processing }"
                    >
                        <Input
                            name="q"
                            type="search"
                            required
                            maxlength="255"
                            placeholder="yourname.com"
                            aria-label="Domain name"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                        />
                        <Button
                            type="submit"
                            size="icon"
                            class="shrink-0"
                            aria-label="Search"
                            :disabled="processing"
                            ><Search aria-hidden="true"
                        /></Button>
                    </Form>
                </section>

                <section
                    class="rounded-2xl border bg-card p-5 shadow-sm"
                    aria-labelledby="details-title"
                >
                    <div class="flex items-center justify-between">
                        <h2 id="details-title" class="font-semibold">
                            Your details
                        </h2>
                        <Button
                            size="icon"
                            variant="ghost"
                            class="-mr-2 size-8"
                            as-child
                        >
                            <Link
                                :href="editProfile()"
                                aria-label="Change your name and email address"
                                ><Pencil aria-hidden="true"
                            /></Link>
                        </Button>
                    </div>
                    <address
                        class="mt-2 space-y-0.5 text-sm break-words text-muted-foreground not-italic"
                    >
                        <p class="font-medium text-foreground">
                            {{ page.props.auth.user.name }}
                        </p>
                        <p>{{ page.props.auth.user.email }}</p>
                        <p
                            v-for="line in address"
                            :key="line!"
                            class="whitespace-pre-line"
                        >
                            {{ line }}
                        </p>
                    </address>
                </section>

                <section
                    v-if="page.props.support.email || page.props.support.phone"
                    class="rounded-2xl border bg-card p-5 text-sm shadow-sm"
                    aria-labelledby="help-title"
                >
                    <h2 id="help-title" class="text-base font-semibold">
                        Need help?
                    </h2>
                    <a
                        v-if="page.props.support.email"
                        :href="`mailto:${page.props.support.email}`"
                        class="mt-2 block break-all text-primary hover:underline"
                        >{{ page.props.support.email }}</a
                    >
                    <a
                        v-if="page.props.support.phone"
                        :href="`tel:${page.props.support.phone.replace(/[^+0-9]/g, '')}`"
                        class="mt-1 block text-primary hover:underline"
                        >{{ page.props.support.phone }}</a
                    >
                </section>

                <Button variant="outline" class="w-full" as-child>
                    <Link :href="home()"
                        ><ShoppingCart aria-hidden="true" /> Order hosting</Link
                    >
                </Button>
            </aside>
        </div>
    </div>
</template>
