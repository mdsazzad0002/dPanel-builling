<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Ban, Clock, Globe, Plus, Server, Wallet, Wrench } from '@lucide/vue';
import { computed } from 'vue';
import DashboardTile from '@/components/DashboardTile.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServerStatusBadge from '@/components/ServerStatusBadge.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { create as addCoupon } from '@/routes/admin/coupons';
import { index as domains } from '@/routes/admin/domains';
import {
    index as invoices,
    show as showInvoice,
} from '@/routes/admin/invoices';
import { create as addPlan } from '@/routes/admin/plans';
import {
    create as addServer,
    index as servers,
    show as showServer,
} from '@/routes/admin/servers';
import {
    index as services,
    show as showService,
} from '@/routes/admin/services';
import type { InvoiceRow } from '@/types/billing';
import type { Server as ServerRow } from '@/types/server';
import type { ServiceRow } from '@/types/service';

export type StaffCounts = {
    review: number;
    attention: number;
    terminate: number;
    domains: number;
    overdue: number;
    servers: number;
};

export type StaffLatest = {
    invoices: (InvoiceRow & { customer: string })[];
    services: (ServiceRow & { customer: string })[];
    servers: Pick<ServerRow, 'id' | 'name' | 'status' | 'is_active'>[];
};

const props = defineProps<{ staff: StaffCounts; latest: StaffLatest }>();

const tiles = computed(() => [
    {
        label: 'Payments to check',
        count: props.staff.review,
        icon: Wallet,
        href: invoices({ query: { filter: 'review' } }),
        tone: 'emerald' as const,
    },
    {
        label: 'Overdue invoices',
        count: props.staff.overdue,
        icon: Clock,
        href: invoices({ query: { filter: 'overdue' } }),
        tone: 'red' as const,
    },
    {
        label: 'Hosting that needs attention',
        count: props.staff.attention,
        icon: Wrench,
        href: services({ query: { filter: 'attention' } }),
        tone: 'amber' as const,
    },
    {
        label: 'Hosting to terminate',
        count: props.staff.terminate,
        icon: Ban,
        href: services({ query: { filter: 'terminate' } }),
        tone: 'slate' as const,
    },
    {
        label: 'Domains to do',
        count: props.staff.domains,
        icon: Globe,
        href: domains({ query: { filter: 'attention' } }),
        tone: 'sky' as const,
    },
    {
        label: 'Servers with a problem',
        count: props.staff.servers,
        icon: Server,
        href: servers(),
        tone: 'violet' as const,
    },
]);
</script>

<template>
    <ul class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
        <li v-for="tile in tiles" :key="tile.label">
            <DashboardTile v-bind="tile" />
        </li>
    </ul>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="min-w-0 space-y-6">
            <section
                class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                aria-labelledby="latest-invoices"
            >
                <div
                    class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-5"
                >
                    <h2 id="latest-invoices" class="font-semibold">
                        Latest invoices
                    </h2>
                    <Button variant="ghost" size="sm" as-child
                        ><Link :href="invoices()">All invoices</Link></Button
                    >
                </div>
                <p
                    v-if="!latest.invoices.length"
                    class="p-6 text-center text-sm text-muted-foreground"
                >
                    Nothing yet.
                </p>
                <ul v-else class="divide-y">
                    <li v-for="invoice in latest.invoices" :key="invoice.id">
                        <Link
                            :href="showInvoice(invoice.id)"
                            class="flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-5"
                        >
                            <span class="min-w-0"
                                ><span class="block font-medium">{{
                                    invoice.number
                                }}</span
                                ><span
                                    class="block truncate text-muted-foreground"
                                    >{{ invoice.customer }} ·
                                    {{ formatDate(invoice.created_at) }}</span
                                ></span
                            >
                            <span
                                class="flex shrink-0 items-center gap-3 font-medium tabular-nums"
                                >{{
                                    formatMoney(
                                        invoice.total,
                                        invoice.currency,
                                    )
                                }}<InvoiceStatusBadge :invoice="invoice"
                            /></span>
                        </Link>
                    </li>
                </ul>
            </section>
            <section
                class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                aria-labelledby="latest-services"
            >
                <div
                    class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-5"
                >
                    <h2 id="latest-services" class="font-semibold">
                        Newest hosting
                    </h2>
                    <Button variant="ghost" size="sm" as-child
                        ><Link :href="services()">All hosting</Link></Button
                    >
                </div>
                <p
                    v-if="!latest.services.length"
                    class="p-6 text-center text-sm text-muted-foreground"
                >
                    Nothing yet.
                </p>
                <ul v-else class="divide-y">
                    <li v-for="service in latest.services" :key="service.id">
                        <Link
                            :href="showService(service.id)"
                            class="flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-5"
                        >
                            <span class="min-w-0"
                                ><span class="block truncate font-medium">{{
                                    service.plan_name
                                }}</span
                                ><span
                                    class="block truncate text-muted-foreground"
                                    >{{ service.customer }} ·
                                    {{ formatDate(service.created_at) }}</span
                                ></span
                            >
                            <ServiceStatusBadge
                                class="shrink-0"
                                :status="service.status"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
        <aside class="space-y-6">
            <section
                class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                aria-labelledby="latest-servers"
            >
                <div
                    class="flex items-center justify-between gap-4 border-b bg-muted/30 px-4 py-3 sm:px-5"
                >
                    <h2 id="latest-servers" class="font-semibold">Servers</h2>
                    <Button variant="ghost" size="sm" as-child
                        ><Link :href="servers()">All</Link></Button
                    >
                </div>
                <p
                    v-if="!latest.servers.length"
                    class="p-6 text-center text-sm text-muted-foreground"
                >
                    Nothing yet.
                </p>
                <ul v-else class="divide-y">
                    <li v-for="server in latest.servers" :key="server.id">
                        <Link
                            :href="showServer(server.id)"
                            class="flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-5"
                        >
                            <span class="min-w-0 truncate font-medium">{{
                                server.name
                            }}</span>
                            <ServerStatusBadge
                                v-if="server.is_active"
                                class="shrink-0"
                                :status="server.status"
                            /><span
                                v-else
                                class="shrink-0 text-muted-foreground"
                                >Checks off</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>
            <nav class="grid gap-2" aria-label="Add">
                <Button variant="outline" as-child
                    ><Link :href="addPlan()"
                        ><Plus aria-hidden="true" /> Add plan</Link
                    ></Button
                >
                <Button variant="outline" as-child
                    ><Link :href="addCoupon()"
                        ><Plus aria-hidden="true" /> Add coupon</Link
                    ></Button
                >
                <Button variant="outline" as-child
                    ><Link :href="addServer()"
                        ><Plus aria-hidden="true" /> Add server</Link
                    ></Button
                >
            </nav>
        </aside>
    </div>
</template>
