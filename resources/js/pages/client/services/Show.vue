<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpCircle,
    CircleAlert,
    Clock,
    Cpu,
    MemoryStick,
    Database,
    ExternalLink,
    Gauge,
    Globe,
    HardDrive,
    ListTree,
    Mail,
    ReceiptText,
    Server,
} from '@lucide/vue';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, ref } from 'vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import VpsPanel from '@/components/VpsPanel.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    cycleLabels,
    formatDate,
    formatMoney,
    formatStorage,
} from '@/lib/format';
import { show as showInvoice } from '@/routes/invoices';
import { index, login, upgrade } from '@/routes/services';
import { index as dnsIndex } from '@/routes/services/dns';
import type { InvoiceRow } from '@/types/billing';
import type { PackageLimits } from '@/types/plan';
import type { CustomerServiceRow, VpsDetails, VpsState } from '@/types/service';

const props = defineProps<{
    service: CustomerServiceRow & {
        limits: PackageLimits | null;
        suspend_reason: string | null;
        delete_after: string | null;
    };
    open_upgrade: { plan_name: string; unpaid_invoice: number | null } | null;
    renewal: {
        id: number;
        number: string;
        balance: number;
        currency: string;
        due_at: string | null;
        is_overdue: boolean;
    } | null;
    is_suspended_for_payment: boolean;
    upgrades: {
        id: number;
        name: string;
        description: string | null;
        /** Each cycle, without tax. */
        amount: number;
        limits: PackageLimits | null;
        tax_name: string | null;
        tax: number;
        /** To pay now, with tax. */
        total: number;
    }[];
    invoices: InvoiceRow[];
    /** Only for a virtual server. */
    vps: VpsDetails | null;
    /** Deferred: undefined while it loads, null when Proxmox does not answer. */
    vps_state?: VpsState | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Hosting', href: index() }] },
});

const page = usePage();

const limitRows = (limits: PackageLimits) =>
    limits.cpu_cores
        ? [
              { label: 'CPU', value: `${limits.cpu_cores} vCPU`, icon: Cpu },
              {
                  label: 'Memory',
                  value: formatStorage(limits.memory_mb ?? 0),
                  icon: MemoryStick,
              },
              {
                  label: 'Disk',
                  value: formatStorage(limits.storage_mb),
                  icon: HardDrive,
              },
              {
                  label: 'Monthly traffic',
                  value: limits.bandwidth_gb
                      ? `${limits.bandwidth_gb} GB`
                      : 'Unlimited',
                  icon: Gauge,
              },
          ]
        : hostingRows(limits);
const hostingRows = (limits: PackageLimits) => [
    {
        label: 'Storage',
        value: formatStorage(limits.storage_mb),
        icon: HardDrive,
    },
    { label: 'Websites', value: String(limits.websites), icon: Globe },
    { label: 'Databases', value: String(limits.databases), icon: Database },
    { label: 'Mailboxes', value: String(limits.mailboxes), icon: Mail },
    {
        label: 'Monthly bandwidth',
        value: limits.bandwidth_gb ? `${limits.bandwidth_gb} GB` : 'Unlimited',
        icon: Gauge,
    },
];
const current = computed(() =>
    props.service.limits ? limitRows(props.service.limits) : [],
);

const notice = computed(() => {
    const { status, suspend_reason, delete_after } = props.service;
    const thing = props.vps ? 'server' : 'hosting';

    switch (status) {
        case 'pending':
        case 'failed':
            return {
                icon: Clock,
                tone: 'border-sky-500/30 bg-sky-500/10',
                title: `We are setting up your ${thing}`,
                text: 'You will get an email when it is ready. There is nothing you need to do.',
            };
        case 'suspended':
            return {
                icon: CircleAlert,
                tone: 'border-amber-500/30 bg-amber-500/10',
                title: `Your ${thing} is suspended`,
                text: props.is_suspended_for_payment
                    ? props.vps
                        ? 'Your renewal invoice is not paid, so your server was turned off. When you pay it, it starts again within a few minutes.'
                        : 'Your renewal invoice is not paid. When you pay it, your websites and mail work again within a few minutes.'
                    : suspend_reason
                      ? `Reason: ${suspend_reason}`
                      : 'Please contact us to open it again.',
            };
        case 'terminated':
            return {
                icon: CircleAlert,
                tone: 'bg-muted/50',
                title: `Your ${thing} is closed`,
                text:
                    delete_after && new Date(delete_after) > new Date()
                        ? `We keep your data until ${formatDate(delete_after)}. Contact us before then if you want it back.`
                        : 'It can no longer be restored.',
            };
        default:
            return null;
    }
});

const tabs = computed(() =>
    [
        { key: 'overview', label: 'Overview', isShown: true },
        {
            key: 'upgrade',
            label: 'Upgrade',
            isShown: props.upgrades.length > 0,
        },
        {
            key: 'invoices',
            label: 'Invoices',
            isShown: props.invoices.length > 0,
        },
    ].filter((tab) => tab.isShown),
);
// ?tab=upgrade, from the menu in the list.
const wanted = ref(
    new URLSearchParams(page.url.split('?')[1] ?? '').get('tab') ?? '',
);
const tab = computed({
    get: () =>
        tabs.value.some((item) => item.key === wanted.value)
            ? wanted.value
            : 'overview',
    set: (value: string) => (wanted.value = value),
});
</script>

<template>
    <Head :title="service.plan_name" />

    <div class="max-w-5xl space-y-6 px-4 py-6">
        <section
            class="rounded-2xl border bg-card text-card-foreground shadow-sm"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6"
            >
                <div class="flex min-w-0 items-center gap-4">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Server class="size-6" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 space-y-1.5">
                        <h1
                            class="text-xl font-semibold tracking-tight break-words"
                        >
                            {{ service.plan_name }}
                        </h1>
                        <ServiceStatusBadge
                            :status="service.status"
                            for-customer
                        />
                    </div>
                </div>
                <div
                    v-if="service.has_panel"
                    class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row-reverse"
                >
                    <Form
                        v-bind="login.form(service.id)"
                        class="w-full sm:w-auto"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            size="lg"
                            class="w-full"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            <ExternalLink v-else aria-hidden="true" />
                            Open control panel
                        </Button>
                    </Form>
                    <Button variant="outline" size="lg" as-child>
                        <Link :href="dnsIndex(service.id)">
                            <ListTree aria-hidden="true" />
                            DNS records
                        </Link>
                    </Button>
                </div>
            </div>
            <dl class="grid gap-5 border-t p-5 text-sm sm:grid-cols-3 sm:px-6">
                <div>
                    <dt class="text-muted-foreground">Price</dt>
                    <dd class="mt-1 font-medium tabular-nums">
                        {{ formatMoney(service.amount, service.currency) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Billing cycle</dt>
                    <dd class="mt-1 font-medium">
                        {{ cycleLabels[service.cycle] }}
                    </dd>
                </div>
                <div v-if="service.status !== 'terminated'">
                    <dt class="text-muted-foreground">Next due date</dt>
                    <dd class="mt-1 font-medium tabular-nums">
                        {{
                            service.next_due_at
                                ? formatDate(service.next_due_at)
                                : `Set when your ${vps ? 'server' : 'hosting'} is ready`
                        }}
                    </dd>
                </div>
            </dl>
        </section>

        <p
            v-if="page.props.errors.service"
            role="alert"
            class="rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm"
        >
            {{ page.props.errors.service }}
        </p>

        <div
            v-if="notice"
            class="flex gap-3 rounded-xl border p-4 text-sm sm:p-5"
            :class="notice.tone"
        >
            <component
                :is="notice.icon"
                class="mt-0.5 size-5 shrink-0"
                aria-hidden="true"
            />
            <div class="min-w-0 space-y-1">
                <h2 class="font-medium">{{ notice.title }}</h2>
                <p class="break-words">{{ notice.text }}</p>
            </div>
        </div>

        <section
            v-if="renewal"
            class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-card p-5 text-card-foreground shadow-sm"
            :class="{ 'border-amber-500/40': renewal.is_overdue }"
        >
            <div class="flex min-w-0 items-center gap-4">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg"
                    :class="
                        renewal.is_overdue
                            ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300'
                            : 'bg-primary/10 text-primary'
                    "
                >
                    <ReceiptText class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 text-sm">
                    <h2 class="font-medium">
                        Renewal:
                        <span class="tabular-nums">{{
                            formatMoney(renewal.balance, renewal.currency)
                        }}</span>
                    </h2>
                    <p class="mt-0.5 text-muted-foreground">
                        {{ renewal.is_overdue ? 'Was due on' : 'Due on' }}
                        {{ formatDate(renewal.due_at) }}, invoice
                        {{ renewal.number }}
                    </p>
                </div>
            </div>
            <Button
                :variant="renewal.is_overdue ? 'default' : 'outline'"
                as-child
            >
                <Link :href="showInvoice(renewal.id)">Pay invoice</Link>
            </Button>
        </section>

        <section
            v-if="open_upgrade"
            class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-card p-5 text-card-foreground shadow-sm"
        >
            <div class="flex min-w-0 items-center gap-4">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                >
                    <ArrowUpCircle class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 text-sm">
                    <h2 class="font-medium break-words">
                        Upgrade to {{ open_upgrade.plan_name }}
                    </h2>
                    <p class="mt-0.5 text-muted-foreground">
                        {{
                            open_upgrade.unpaid_invoice
                                ? 'Your plan changes when the invoice is paid.'
                                : 'It is paid. We are changing your plan and will email you.'
                        }}
                    </p>
                </div>
            </div>
            <Button
                v-if="open_upgrade.unpaid_invoice"
                variant="outline"
                as-child
            >
                <Link :href="showInvoice(open_upgrade.unpaid_invoice)"
                    >View invoice</Link
                >
            </Button>
        </section>

        <TabsRoot v-model="tab">
            <TabsList
                v-if="tabs.length > 1"
                class="mb-6 flex gap-1 overflow-x-auto border-b"
                aria-label="About this hosting"
            >
                <TabsTrigger
                    v-for="item in tabs"
                    :key="item.key"
                    :value="item.key"
                    class="-mb-px border-b-2 border-transparent px-4 py-2.5 text-sm font-medium whitespace-nowrap text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset data-[state=active]:border-primary data-[state=active]:text-foreground"
                    >{{ item.label }}</TabsTrigger
                >
            </TabsList>
            <TabsContent value="overview" class="space-y-6 outline-none">
                <VpsPanel
                    v-if="
                        vps && ['active', 'suspended'].includes(service.status)
                    "
                    :service-id="service.id"
                    :is-active="service.status === 'active'"
                    :vps="vps"
                    :state="vps_state"
                />

                <section
                    v-if="current.length && service.status !== 'terminated'"
                >
                    <h2 class="mb-3 font-medium">What your plan includes</h2>
                    <dl
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3"
                        :class="vps ? 'lg:grid-cols-4' : 'lg:grid-cols-5'"
                    >
                        <div
                            v-for="row in current"
                            :key="row.label"
                            class="flex flex-col rounded-2xl border bg-card p-4 text-card-foreground shadow-sm"
                        >
                            <dt class="text-sm text-muted-foreground">
                                <span
                                    class="mb-3 flex size-8 items-center justify-center rounded-lg bg-muted text-foreground"
                                >
                                    <component
                                        :is="row.icon"
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                                {{ row.label }}
                            </dt>
                            <dd class="mt-auto pt-1 font-semibold tabular-nums">
                                {{ row.value }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </TabsContent>
            <TabsContent value="upgrade" class="outline-none">
                <section>
                    <h2 class="font-medium">Need more room?</h2>
                    <p class="mt-1 mb-4 text-sm text-muted-foreground">
                        Pay only the difference for the days left until
                        {{ formatDate(service.next_due_at) }}. The new price
                        counts from then on.
                    </p>
                    <ul class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="option in upgrades"
                            :key="option.id"
                            class="flex min-w-0 flex-col rounded-2xl border bg-card p-5 text-card-foreground shadow-sm"
                        >
                            <h3
                                class="font-semibold tracking-tight break-words"
                            >
                                {{ option.name }}
                            </h3>
                            <p
                                v-if="option.description"
                                class="mt-1 text-sm break-words text-muted-foreground"
                            >
                                {{ option.description }}
                            </p>
                            <p class="mt-4 text-2xl font-semibold tabular-nums">
                                {{
                                    formatMoney(option.amount, service.currency)
                                }}
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                    >{{ cycleLabels[service.cycle]
                                    }}<template v-if="option.tax_name"
                                        >, plus {{ option.tax_name }}</template
                                    ></span
                                >
                            </p>
                            <dl
                                v-if="option.limits"
                                class="mt-4 space-y-2 border-t pt-4 text-sm"
                            >
                                <div
                                    v-for="(row, position) in limitRows(
                                        option.limits,
                                    )"
                                    :key="row.label"
                                    class="flex flex-wrap justify-between gap-x-3"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ row.label }}
                                    </dt>
                                    <dd
                                        class="flex items-center gap-1.5 font-medium tabular-nums"
                                    >
                                        <template
                                            v-if="
                                                current[position] &&
                                                current[position].value !==
                                                    row.value
                                            "
                                        >
                                            <span
                                                class="font-normal text-muted-foreground"
                                                >{{
                                                    current[position].value
                                                }}</span
                                            >
                                            <ArrowRight
                                                class="size-3 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only">becomes</span>
                                        </template>
                                        {{ row.value }}
                                    </dd>
                                </div>
                            </dl>
                            <div class="mt-auto pt-5">
                                <div class="rounded-lg bg-muted/60 p-3 text-sm">
                                    <p
                                        class="flex flex-wrap justify-between gap-x-3"
                                    >
                                        <span>Pay now</span>
                                        <span
                                            class="font-semibold tabular-nums"
                                            >{{
                                                formatMoney(
                                                    option.total,
                                                    service.currency,
                                                )
                                            }}</span
                                        >
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        <template v-if="option.tax"
                                            >Includes
                                            {{
                                                formatMoney(
                                                    option.tax,
                                                    service.currency,
                                                )
                                            }}
                                            {{ option.tax_name }}. </template
                                        >Until
                                        {{ formatDate(service.next_due_at) }}
                                    </p>
                                </div>
                                <Form
                                    v-bind="upgrade.form(service.id)"
                                    :transform="
                                        () => ({
                                            plan: option.id,
                                            total: option.total,
                                        })
                                    "
                                    class="mt-3"
                                    v-slot="{ processing }"
                                >
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        class="h-auto min-h-9 w-full whitespace-normal"
                                        :disabled="processing"
                                    >
                                        <Spinner v-if="processing" />
                                        Upgrade to {{ option.name }}
                                    </Button>
                                </Form>
                            </div>
                        </li>
                    </ul>
                    <p class="mt-3 text-sm text-muted-foreground">
                        You get an invoice first. Your plan changes when it is
                        paid.
                    </p>
                </section>
            </TabsContent>
            <TabsContent value="invoices" class="outline-none">
                <section>
                    <ul
                        class="divide-y overflow-hidden rounded-2xl border bg-card text-sm text-card-foreground shadow-sm"
                    >
                        <li v-for="invoice in invoices" :key="invoice.id">
                            <Link
                                :href="showInvoice(invoice.id)"
                                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3.5 transition-colors outline-none hover:bg-muted/50 focus-visible:bg-muted"
                            >
                                <span class="min-w-0">
                                    <span class="font-medium break-all">{{
                                        invoice.number
                                    }}</span>
                                    <span class="ml-2 text-muted-foreground">{{
                                        formatDate(invoice.created_at)
                                    }}</span>
                                </span>
                                <span class="flex items-center gap-3">
                                    <InvoiceStatusBadge :invoice="invoice" />
                                    <span class="font-medium tabular-nums">{{
                                        formatMoney(
                                            invoice.total,
                                            invoice.currency,
                                        )
                                    }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                </section>
            </TabsContent>
        </TabsRoot>
    </div>
</template>
