<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import PageTabs from '@/components/PageTabs.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import StatusPill from '@/components/StatusPill.vue';
import TicketStatusBadge from '@/components/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    actionLabel,
    countryName,
    formatDate,
    formatDateTime,
    formatMoney,
} from '@/lib/format';
import {
    credit as changeCredit,
    index,
    login,
    role,
} from '@/routes/admin/customers';
import { show as showDomain } from '@/routes/admin/domains';
import {
    index as allInvoices,
    show as showInvoice,
} from '@/routes/admin/invoices';
import { show as showService } from '@/routes/admin/services';
import { show as showTicket } from '@/routes/admin/tickets';
import type { User } from '@/types';
import type { InvoiceRow } from '@/types/billing';
import type { DomainRow } from '@/types/domain';
import type { ServiceRow } from '@/types/service';
import type { TicketRow } from '@/types/ticket';

const props = defineProps<{
    customer: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        role: User['role'];
        has_two_factor: boolean;
        email_verified_at: string | null;
        created_at: string;
    };
    profile: Record<string, string | null> | null;
    /** By currency. */
    credit: Record<string, number>;
    credits: {
        id: number;
        currency: string;
        amount: number;
        reason: string;
        created_at: string;
    }[];
    currencies: string[];
    services: ServiceRow[];
    domains: DomainRow[];
    /** The newest ten, as the tickets. */
    invoices: InvoiceRow[];
    tickets: TicketRow[];
    logins: {
        id: number;
        action: string;
        ip: string | null;
        by: string | null;
        created_at: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All customers', href: index() }] },
});

const page = usePage();
const control =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30';
const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'services', label: 'Hosting' },
    { key: 'domains', label: 'Domains' },
    { key: 'invoices', label: 'Invoices' },
    { key: 'credit', label: 'Credit' },
    { key: 'tickets', label: 'Tickets' },
];

const account = computed(() => [
    { label: 'Customer since', value: formatDate(props.customer.created_at) },
    {
        label: 'Email checked',
        value: props.customer.email_verified_at
            ? formatDate(props.customer.email_verified_at)
            : 'No',
    },
    { label: 'Phone for logging in', value: props.customer.phone ?? '–' },
    {
        label: 'Two-factor authentication',
        value: props.customer.has_two_factor ? 'On' : 'Off',
    },
]);
const billing = computed(() => [
    { label: 'Company', value: props.profile?.company },
    { label: 'Phone', value: props.profile?.phone },
    {
        label: 'Address',
        value: [
            props.profile?.address,
            props.profile?.city,
            props.profile?.state,
            props.profile?.postcode,
            countryName(props.profile?.country ?? null),
        ]
            .filter(Boolean)
            .join(', '),
    },
    { label: 'Tax number', value: props.profile?.tax_number },
]);
</script>

<template>
    <Head :title="customer.name" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader :title="customer.name" :description="customer.email">
            <template #status>
                <StatusPill v-if="customer.role !== 'client'" tone="sky">{{
                    customer.role === 'admin' ? 'Administrator' : 'Staff'
                }}</StatusPill>
            </template>
            <Form
                v-if="customer.role === 'client'"
                v-bind="login.form(customer.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing"
                    >Log in as customer</Button
                >
            </Form>
        </PageHeader>
        <InputError role="alert" :message="page.props.errors.login" />

        <PageTabs :tabs="tabs" label="About this customer">
            <template #overview>
                <div class="grid items-start gap-6 lg:grid-cols-2">
                    <section
                        v-for="part in [
                            { title: 'Account', rows: account },
                            { title: 'Billing details', rows: billing },
                        ]"
                        :key="part.title"
                        class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                    >
                        <h2 class="mb-3 font-medium">{{ part.title }}</h2>
                        <dl
                            class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2"
                        >
                            <template
                                v-for="item in part.rows"
                                :key="item.label"
                            >
                                <dt class="text-muted-foreground">
                                    {{ item.label }}
                                </dt>
                                <dd class="wrap-anywhere">
                                    {{ item.value || '–' }}
                                </dd>
                            </template>
                        </dl>
                    </section>
                    <section
                        class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                    >
                        <h2 class="mb-3 font-medium">Last logins</h2>
                        <p v-if="!logins.length" class="text-muted-foreground">
                            None yet.
                        </p>
                        <ul class="space-y-2">
                            <li
                                v-for="item in logins"
                                :key="item.id"
                                class="flex flex-wrap justify-between gap-x-4"
                            >
                                <span
                                    >{{ actionLabel(item.action)
                                    }}<template v-if="item.by"
                                        >: {{ item.by }}</template
                                    ></span
                                >
                                <span class="text-muted-foreground"
                                    >{{ formatDateTime(item.created_at)
                                    }}<template v-if="item.ip"
                                        >, {{ item.ip }}</template
                                    ></span
                                >
                            </li>
                        </ul>
                    </section>
                    <section
                        v-if="customer.role !== 'admin'"
                        class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                    >
                        <h2 class="mb-1 font-medium">Role</h2>
                        <p class="mb-3 text-muted-foreground">
                            Staff can read and answer all tickets, and nothing
                            else of other customers.
                        </p>
                        <Form
                            v-bind="role.form(customer.id)"
                            v-slot="{ errors, processing }"
                        >
                            <input
                                type="hidden"
                                name="role"
                                :value="
                                    customer.role === 'staff'
                                        ? 'client'
                                        : 'staff'
                                "
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                :disabled="processing"
                                >{{
                                    customer.role === 'staff'
                                        ? 'Make a customer again'
                                        : 'Make staff'
                                }}</Button
                            >
                            <InputError :message="errors.role" />
                        </Form>
                    </section>
                </div>
            </template>
            <template #services>
                <p
                    v-if="!services.length"
                    class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No hosting.
                </p>
                <ul
                    v-else
                    class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <li v-for="service in services" :key="service.id">
                        <Link
                            :href="showService(service.id)"
                            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50 sm:px-5"
                        >
                            <span class="min-w-0 wrap-anywhere"
                                ><span class="font-medium">{{
                                    service.plan_name
                                }}</span> <span class="text-muted-foreground"
                                    >next due
                                    {{ formatDate(service.next_due_at) }}</span
                                ></span
                            >
                            <ServiceStatusBadge :status="service.status"
                        /></Link>
                    </li>
                </ul>
            </template>
            <template #domains>
                <p
                    v-if="!domains.length"
                    class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No domains.
                </p>
                <ul
                    v-else
                    class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <li v-for="domain in domains" :key="domain.id">
                        <Link
                            :href="showDomain(domain.id)"
                            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50 sm:px-5"
                        >
                            <span class="min-w-0 wrap-anywhere"
                                ><span class="font-medium">{{
                                    domain.name
                                }}</span> <span class="text-muted-foreground"
                                    >until
                                    {{ formatDate(domain.expires_at) }}</span
                                ></span
                            >
                            <DomainStatusBadge :status="domain.status"
                        /></Link>
                    </li>
                </ul>
            </template>
            <template #invoices>
                <p
                    v-if="!invoices.length"
                    class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No invoices.
                </p>
                <ul
                    v-else
                    class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <li v-for="invoice in invoices" :key="invoice.id">
                        <Link
                            :href="showInvoice(invoice.id)"
                            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50 sm:px-5"
                        >
                            <span
                                ><span class="font-medium">{{
                                    invoice.number
                                }}</span> <span class="text-muted-foreground">{{
                                    formatDate(invoice.created_at)
                                }}</span></span
                            >
                            <span class="flex items-center gap-3 tabular-nums"
                                >{{
                                    formatMoney(
                                        invoice.total,
                                        invoice.currency,
                                    )
                                }}<InvoiceStatusBadge
                                    :invoice="invoice" /></span
                        ></Link>
                    </li>
                </ul>
                <Button
                    v-if="invoices.length === 10"
                    class="mt-3"
                    variant="ghost"
                    size="sm"
                    as-child
                    ><Link
                        :href="
                            allInvoices({ query: { search: customer.email } })
                        "
                        >All invoices</Link
                    ></Button
                >
            </template>
            <template #credit>
                <div
                    class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]"
                >
                    <section
                        class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                    >
                        <h2 class="mb-3 font-medium">
                            Credit:
                            {{
                                Object.entries(credit)
                                    .map(([code, amount]) =>
                                        formatMoney(amount, code),
                                    )
                                    .join(', ') || 'none'
                            }}
                        </h2>
                        <ul class="divide-y">
                            <li
                                v-for="item in credits"
                                :key="item.id"
                                class="flex justify-between gap-4 py-2"
                            >
                                <span class="min-w-0 wrap-anywhere"
                                    >{{ item.reason }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            formatDateTime(item.created_at)
                                        }}</span
                                    ></span
                                >
                                <span class="whitespace-nowrap tabular-nums">{{
                                    formatMoney(item.amount, item.currency)
                                }}</span>
                            </li>
                        </ul>
                    </section>
                    <Form
                        v-bind="changeCredit.form(customer.id)"
                        class="grid gap-4 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                        reset-on-success
                        v-slot="{ errors, processing }"
                    >
                        <h2 class="font-medium">Change the credit</h2>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-2">
                                <Label for="direction">What</Label>
                                <select
                                    id="direction"
                                    name="direction"
                                    :class="control"
                                >
                                    <option value="add">Add</option>
                                    <option value="take">Take away</option>
                                </select>
                            </div>
                            <div class="grid gap-2">
                                <Label for="currency">Currency</Label>
                                <select
                                    id="currency"
                                    name="currency"
                                    :class="control"
                                >
                                    <option
                                        v-for="code in currencies"
                                        :key="code"
                                    >
                                        {{ code }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="amount">Amount</Label>
                            <Input
                                id="amount"
                                name="amount"
                                required
                                inputmode="decimal"
                            />
                            <InputError
                                :message="errors.amount ?? errors.currency"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="reason">Reason</Label>
                            <Input
                                id="reason"
                                name="reason"
                                required
                                maxlength="255"
                            />
                            <InputError :message="errors.reason" />
                        </div>
                        <p class="text-muted-foreground">
                            Renewals use it by themselves. For other invoices
                            the customer chooses.
                        </p>
                        <Button type="submit" :disabled="processing"
                            >Save</Button
                        >
                    </Form>
                </div>
            </template>
            <template #tickets>
                <p
                    v-if="!tickets.length"
                    class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    No tickets.
                </p>
                <ul
                    v-else
                    class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <li v-for="ticket in tickets" :key="ticket.id">
                        <Link
                            :href="showTicket(ticket.id)"
                            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50 sm:px-5"
                        >
                            <span class="min-w-0 wrap-anywhere"
                                ><span class="font-medium">{{
                                    ticket.subject
                                }}</span> <span class="text-muted-foreground">{{
                                    formatDate(ticket.created_at)
                                }}</span></span
                            >
                            <TicketStatusBadge :status="ticket.status"
                        /></Link>
                    </li>
                </ul>
            </template>
        </PageTabs>
    </div>
</template>
