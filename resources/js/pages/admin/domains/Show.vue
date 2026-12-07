<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, Eye, RefreshCw, RotateCcw, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    countryName,
    formatDate,
    formatDateTime,
    formatMoney,
} from '@/lib/format';
import { done, retry } from '@/routes/admin/domain-orders';
import {
    close as closeDomain,
    index,
    nameservers as changeNameservers,
    sync,
} from '@/routes/admin/domains';
import { show as showInvoice } from '@/routes/admin/invoices';
import type { InvoiceRow } from '@/types/billing';
import type { DomainRow } from '@/types/domain';

type Contact = Record<string, string | null>;
type WaitingOrder = {
    id: number;
    action: 'register' | 'transfer' | 'renew';
    years: number;
    nameservers: string[] | null;
    contact: Contact | null;
    error: string;
    has_auth_code: boolean;
    expected_end: string | null;
};

const props = defineProps<{
    domain: DomainRow & {
        currency: string;
        nameservers: string[] | null;
        is_locked: boolean | null;
        registrar: string;
        is_automatic: boolean;
        registered_at: string | null;
        synced_at: string | null;
    };
    customer: { name: string; email: string };
    owner: Contact | null;
    waiting: WaitingOrder[];
    /** By order; only there after the staff asked for them. */
    auth_codes?: Record<number, string>;
    is_running: boolean;
    can: { sync: boolean; nameservers: boolean; close: boolean };
    end_dates: { min: string; max: string };
    invoices: InvoiceRow[];
    events: {
        id: number;
        action: string;
        note: string | null;
        by: string;
        created_at: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All domains', href: index() }] },
});

const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'invoices', label: 'Invoices' },
    { key: 'history', label: 'History' },
];

const page = usePage();
const dialog = ref<'nameservers' | 'close' | 'done' | null>(null);
const finishing = ref<WaitingOrder | null>(null);
const close = () => (dialog.value = null);
const onOpenChange = (open: boolean) => {
    if (!open) {
        close();
    }
};
const finish = (order: WaitingOrder) => {
    finishing.value = order;
    dialog.value = 'done';
};

const codesLoading = ref(false);
const showCodes = () =>
    router.reload({
        only: ['auth_codes'],
        onStart: () => (codesLoading.value = true),
        onFinish: () => (codesLoading.value = false),
    });

const years = (count: number) => `${count} ${count === 1 ? 'year' : 'years'}`;

const task = (order: WaitingOrder) =>
    ({
        register: `Register ${props.domain.name} for ${years(order.years)}`,
        transfer: `Transfer ${props.domain.name} to us, with ${years(order.years)}`,
        renew: `Renew ${props.domain.name} for ${years(order.years)}`,
    })[order.action];

const contactRows = (contact: Contact) =>
    [
        { label: 'Name', value: contact.name },
        { label: 'Company', value: contact.company },
        { label: 'Email', value: contact.email },
        { label: 'Phone', value: contact.phone },
        { label: 'Address', value: contact.address },
        { label: 'City', value: contact.city },
        { label: 'State', value: contact.state },
        { label: 'Postcode', value: contact.postcode },
        { label: 'Country', value: countryName(contact.country) },
        { label: 'Tax number', value: contact.tax_number },
    ].filter((row) => row.value);

const details = computed(() => [
    { label: 'Registrar', value: props.domain.registrar },
    { label: 'Registered', value: formatDate(props.domain.registered_at) },
    {
        label: props.domain.status === 'expired' ? 'Ended' : 'Ends',
        value: formatDate(props.domain.expires_at),
    },
    {
        label: 'Renewal invoice',
        value: props.domain.auto_renew ? 'Comes by itself' : 'Off',
    },
    { label: 'Paid in', value: props.domain.currency },
    {
        label: 'Transfer lock',
        value:
            props.domain.is_locked === null
                ? 'Not known'
                : props.domain.is_locked
                  ? 'On'
                  : 'Off',
    },
    ...(props.domain.is_automatic
        ? [
              {
                  label: 'Last compared',
                  value: formatDateTime(props.domain.synced_at),
              },
          ]
        : []),
]);

const actionLabels: Record<string, string> = {
    registered: 'Registered',
    transfer_started: 'Transfer started',
    active: 'Active',
    renewed: 'Renewed',
    expired: 'Expired',
    closed: 'Closed',
    nameservers_changed: 'Nameservers changed',
    locked: 'Transfer lock on',
    unlocked: 'Transfer lock off',
    code_shown: 'Transfer code opened',
    renewal_on: 'Renewal invoices on',
    renewal_off: 'Renewal invoices off',
    waiting: 'Waits for the staff',
};

const card = 'rounded-xl border bg-card p-4 shadow-xs sm:p-6';
const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="`${domain.name}, ${customer.name}`" />

    <div class="max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1
                        class="text-xl font-semibold tracking-tight wrap-anywhere"
                    >
                        {{ domain.name }}
                    </h1>
                    <DomainStatusBadge :status="domain.status" />
                </div>
                <p class="text-sm wrap-anywhere text-muted-foreground">
                    {{ customer.name }}, {{ customer.email }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Form
                    v-if="can.sync"
                    v-bind="sync.form(domain.id)"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        <RefreshCw v-else aria-hidden="true" />
                        Compare with registrar
                    </Button>
                </Form>
                <Button
                    v-if="can.close"
                    variant="outline"
                    class="text-destructive hover:text-destructive dark:text-red-400"
                    @click="dialog = 'close'"
                    >Close</Button
                >
            </div>
        </header>
        <InputError role="alert" :message="page.props.errors.domain" />

        <section
            v-if="waiting.length"
            class="space-y-4 rounded-xl border border-amber-500/40 bg-amber-500/5 p-4 text-sm sm:p-6"
            aria-labelledby="waiting"
        >
            <div class="flex items-center gap-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-800 dark:text-amber-300"
                >
                    <TriangleAlert class="size-5" aria-hidden="true" />
                </span>
                <h2 id="waiting" class="font-medium">
                    The customer paid, and this waits for you
                </h2>
            </div>
            <article
                v-for="order in waiting"
                :key="order.id"
                class="space-y-5 rounded-2xl border bg-card p-4 shadow-sm sm:p-5"
            >
                <div class="space-y-1">
                    <h3 class="text-base font-semibold wrap-anywhere">
                        {{ task(order) }}
                    </h3>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ order.error }}
                    </p>
                </div>
                <div
                    v-if="
                        order.contact ||
                        order.nameservers?.length ||
                        order.has_auth_code
                    "
                    class="grid gap-5 border-t pt-5 md:grid-cols-2"
                >
                    <div v-if="order.contact">
                        <h4 class="mb-2 font-medium">Owner</h4>
                        <dl class="space-y-1.5">
                            <div
                                v-for="row in contactRows(order.contact)"
                                :key="row.label"
                                class="flex gap-4"
                            >
                                <dt class="w-24 shrink-0 text-muted-foreground">
                                    {{ row.label }}
                                </dt>
                                <dd class="min-w-0 wrap-anywhere">
                                    {{ row.value }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div class="space-y-5">
                        <div v-if="order.nameservers?.length">
                            <h4 class="mb-2 font-medium">Nameservers</h4>
                            <ul class="space-y-1.5">
                                <li
                                    v-for="name in order.nameservers"
                                    :key="name"
                                    class="wrap-anywhere"
                                >
                                    {{ name }}
                                </li>
                            </ul>
                        </div>
                        <div v-if="order.has_auth_code">
                            <h4 class="mb-2 font-medium">Auth code</h4>
                            <code
                                v-if="auth_codes?.[order.id]"
                                class="inline-block rounded-md bg-muted px-2.5 py-1.5 wrap-anywhere select-all"
                                >{{ auth_codes[order.id] }}</code
                            >
                            <Button
                                v-else
                                size="sm"
                                variant="outline"
                                :disabled="codesLoading"
                                @click="showCodes"
                            >
                                <Spinner v-if="codesLoading" />
                                <Eye v-else aria-hidden="true" />
                                Show auth code
                            </Button>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-3 border-t pt-5">
                    <Form
                        v-if="domain.is_automatic"
                        v-bind="retry.form(order.id)"
                        class="flex flex-wrap items-end gap-3"
                        v-slot="{ errors, processing }"
                    >
                        <div
                            v-if="order.action === 'transfer'"
                            class="grid gap-2"
                        >
                            <Label :for="`auth_code-${order.id}`"
                                >New auth code (optional)</Label
                            >
                            <Input
                                :id="`auth_code-${order.id}`"
                                name="auth_code"
                                class="sm:w-56"
                                maxlength="255"
                                autocomplete="off"
                                spellcheck="false"
                            />
                            <InputError :message="errors.auth_code" />
                        </div>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            <RotateCcw v-else aria-hidden="true" />
                            Try again
                        </Button>
                    </Form>
                    <Button
                        :variant="domain.is_automatic ? 'outline' : 'default'"
                        @click="finish(order)"
                    >
                        <Check aria-hidden="true" />
                        Mark as done
                    </Button>
                </div>
            </article>
        </section>

        <p
            v-if="is_running"
            class="rounded-xl border border-sky-500/30 bg-sky-500/5 p-4 text-sm"
        >
            A paid order is being carried out. If it does not work, it will be
            shown here.
        </p>
        <p
            v-if="domain.status === 'closed'"
            class="rounded-xl border bg-muted/40 p-4 text-sm"
        >
            This domain is closed. It is no longer with us.
        </p>

        <PageTabs :tabs="tabs" label="About this domain">
            <template #overview>
                <div class="grid items-start gap-6 lg:grid-cols-2">
                    <section :class="card">
                        <h2 class="mb-4 font-medium">Details</h2>
                        <dl class="space-y-3 text-sm">
                            <div
                                v-for="item in details"
                                :key="item.label"
                                class="flex justify-between gap-6"
                            >
                                <dt class="shrink-0 text-muted-foreground">
                                    {{ item.label }}
                                </dt>
                                <dd
                                    class="text-right wrap-anywhere tabular-nums"
                                >
                                    {{ item.value }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section :class="card">
                        <div
                            class="mb-4 flex items-center justify-between gap-4"
                        >
                            <h2 class="font-medium">Nameservers</h2>
                            <Button
                                v-if="can.nameservers"
                                size="sm"
                                variant="outline"
                                aria-label="Change nameservers"
                                @click="dialog = 'nameservers'"
                                >Change</Button
                            >
                        </div>
                        <ul
                            v-if="domain.nameservers?.length"
                            class="space-y-2 text-sm"
                        >
                            <li
                                v-for="name in domain.nameservers"
                                :key="name"
                                class="wrap-anywhere"
                            >
                                {{ name }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            Not set yet.
                        </p>
                    </section>

                    <!-- While an order waits, its owner is already in the box above. -->
                    <section
                        v-if="owner && !waiting.some((order) => order.contact)"
                        :class="card"
                    >
                        <h2 class="mb-4 font-medium">Owner</h2>
                        <dl class="space-y-3 text-sm">
                            <div
                                v-for="row in contactRows(owner)"
                                :key="row.label"
                                class="flex justify-between gap-6"
                            >
                                <dt class="shrink-0 text-muted-foreground">
                                    {{ row.label }}
                                </dt>
                                <dd class="text-right wrap-anywhere">
                                    {{ row.value }}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </template>
            <template #invoices>
                <section :class="card">
                    <h2 class="mb-4 font-medium">Invoices</h2>
                    <p
                        v-if="!invoices.length"
                        class="text-sm text-muted-foreground"
                    >
                        No invoices for this domain.
                    </p>
                    <ul v-else class="divide-y text-sm">
                        <li
                            v-for="invoice in invoices"
                            :key="invoice.id"
                            class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <Link
                                    :href="showInvoice(invoice.id)"
                                    class="font-medium wrap-anywhere underline-offset-4 hover:underline focus-visible:underline"
                                    >{{ invoice.number }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ formatDate(invoice.created_at) }}
                                </div>
                            </div>
                            <div class="flex items-center gap-3 tabular-nums">
                                {{
                                    formatMoney(invoice.total, invoice.currency)
                                }}
                                <InvoiceStatusBadge :invoice="invoice" />
                            </div>
                        </li>
                    </ul>
                </section>
            </template>
            <template #history>
                <section :class="card">
                    <h2 class="mb-4 font-medium">History</h2>
                    <p
                        v-if="!events.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing has happened yet.
                    </p>
                    <ol v-else class="divide-y text-sm">
                        <li
                            v-for="event in events"
                            :key="event.id"
                            class="flex flex-wrap justify-between gap-x-6 gap-y-1 py-3 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p class="font-medium">
                                    {{
                                        actionLabels[event.action] ??
                                        event.action
                                    }}
                                </p>
                                <p
                                    v-if="event.note"
                                    class="wrap-anywhere text-muted-foreground"
                                >
                                    {{ event.note }}
                                </p>
                            </div>
                            <p
                                class="text-xs text-muted-foreground sm:text-right"
                            >
                                {{ event.by }},
                                {{ formatDateTime(event.created_at) }}
                            </p>
                        </li>
                    </ol>
                </section>
            </template>
        </PageTabs>
    </div>

    <Dialog :open="dialog === 'done'" @update:open="onOpenChange">
        <DialogContent v-if="finishing">
            <DialogTitle>Mark as done</DialogTitle>
            <DialogDescription class="wrap-anywhere">
                {{ task(finishing) }}. Do this only after it is finished at the
                registrar. The customer gets an email.
            </DialogDescription>
            <Form
                v-bind="done.form(finishing.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="expires_at">End date at the registrar</Label>
                    <Input
                        id="expires_at"
                        name="expires_at"
                        type="date"
                        required
                        :min="end_dates.min"
                        :max="end_dates.max"
                        :default-value="finishing.expected_end ?? undefined"
                    />
                    <p
                        v-if="finishing.expected_end"
                        class="text-sm text-muted-foreground"
                    >
                        This is what we expect. Check it at the registrar.
                    </p>
                    <InputError :message="errors.expires_at ?? errors.domain" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Mark as done
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'nameservers'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Change nameservers</DialogTitle>
            <DialogDescription>
                <template v-if="domain.is_automatic">
                    They are changed at the registrar now.
                </template>
                <template v-else>
                    Change them at the registrar first. Here you only write down
                    what they are.
                </template>
                The customer gets an email.
            </DialogDescription>
            <Form
                v-bind="changeNameservers.form(domain.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="nameservers">Nameservers, one on a line</Label>
                    <textarea
                        id="nameservers"
                        name="nameservers"
                        rows="4"
                        required
                        maxlength="2000"
                        spellcheck="false"
                        autocapitalize="none"
                        :class="control"
                        :value="domain.nameservers?.join('\n')"
                    ></textarea>
                    <InputError
                        :message="errors.nameservers ?? errors.domain"
                    />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Change nameservers
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'close'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle class="wrap-anywhere"
                >Close {{ domain.name }}?</DialogTitle
            >
            <DialogDescription>
                Nothing happens at the registrar: if the domain is there, it
                stays there. Here the customer can no longer manage or renew it,
                and its unpaid invoices are cancelled. You cannot undo this.
            </DialogDescription>
            <p v-if="waiting.length || is_running" class="text-sm">
                The customer has paid for something that is not done. It will
                not be done, and no money is paid back by itself.
            </p>
            <Form
                v-bind="closeDomain.form(domain.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="note">Note (optional)</Label>
                    <textarea
                        id="note"
                        name="note"
                        rows="3"
                        maxlength="500"
                        :class="control"
                    ></textarea>
                    <p class="text-sm text-muted-foreground">
                        Kept in the history.
                    </p>
                    <InputError :message="errors.note ?? errors.domain" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Close domain
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
