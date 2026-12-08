<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { RotateCcw, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import TransferPanel from '@/components/admin/TransferPanel.vue';
import InputError from '@/components/InputError.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import ServiceUsage from '@/components/ServiceUsage.vue';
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
    cycleLabels,
    formatDate,
    formatDateTime,
    formatMoney,
} from '@/lib/format';
import { show as showCustomer } from '@/routes/admin/customers';
import { show as showInvoice } from '@/routes/admin/invoices';
import { show as showServer } from '@/routes/admin/servers';
import {
    index,
    login,
    owner as changeOwner,
    plan as changePlan,
    restore,
    retry,
    suspend,
    terminate,
} from '@/routes/admin/services';
import { store as startTransfer } from '@/routes/admin/transfers';
import type { InvoiceRow } from '@/types/billing';
import type { ServiceRow } from '@/types/service';
import type { ServiceUsage as ServiceUsageData } from '@/types/usage';
import type { TransferRow } from '@/types/transfer';

const props = defineProps<{
    service: ServiceRow & {
        package_slug: string;
        external_id: string;
        panel_user_id: number | null;
        suspend_reason: string | null;
        activated_at: string | null;
        delete_after: string | null;
    };
    usage?: ServiceUsageData | null;
    customer: { id: number; name: string; email: string };
    server: { id: number; name: string } | null;
    vps: {
        vm_id: number | null;
        hostname: string | null;
        os: string | null;
        ip_address: string | null;
        node: string | null;
    } | null;
    problems: {
        id: number;
        kind: 'new' | 'upgrade';
        plan_name: string;
        error: string;
    }[];
    can: {
        login: boolean;
        suspend: boolean;
        restore: boolean;
        terminate: boolean;
        change_plan: boolean;
        change_owner: boolean;
        move: boolean;
    };
    /** The last move to another server. */
    transfer: TransferRow | null;
    targets: { id: number; name: string }[];
    has_open_upgrade: boolean;
    plans: { id: number; name: string; amount: number }[];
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
    layout: { breadcrumbs: [{ title: 'All hosting', href: index() }] },
});

const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'invoices', label: 'Invoices' },
    { key: 'history', label: 'History' },
];

const page = usePage();
const dialog = ref<'plan' | 'move' | 'owner' | 'suspend' | 'terminate' | null>(
    null,
);
const close = () => (dialog.value = null);
const onOpenChange = (open: boolean) => {
    if (!open) {
        close();
    }
};

const billingDetails = computed(() => [
    {
        label: 'Price, without tax',
        value: `${formatMoney(props.service.amount, props.service.currency)}, ${cycleLabels[props.service.cycle]}`,
    },
    { label: 'Ordered', value: formatDate(props.service.created_at) },
    { label: 'Active since', value: formatDate(props.service.activated_at) },
    { label: 'Next due', value: formatDate(props.service.next_due_at) },
]);
const accountDetails = computed(() => [
    { label: 'Package', value: props.service.package_slug },
    { label: 'External ID', value: props.service.external_id },
    { label: 'dPanel user ID', value: props.service.panel_user_id ?? '–' },
]);

const actionLabels: Record<string, string> = {
    activated: 'Account made',
    imported: 'Taken over from the panel',
    failed: 'Did not work',
    suspended: 'Suspended',
    restored: 'Restored',
    terminated: 'Terminated',
    plan_changed: 'Plan changed',
    upgraded: 'Upgraded',
    renewed: 'Renewed',
    owner_changed: 'Given to another customer',
    move_started: 'Move to another server started',
    move_copied: 'Websites copied to the new server',
    move_failed: 'Move stopped',
    move_cancelled: 'Move cancelled',
    moved: 'Moved to another server',
    unused_closed: 'Unused account closed',
};

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
const textLink =
    'font-medium underline-offset-4 hover:underline focus-visible:underline';
</script>

<template>
    <Head :title="`${service.plan_name}, ${customer.name}`" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="service.plan_name"
            :description="`${customer.name}, ${customer.email}`"
        >
            <template #status
                ><ServiceStatusBadge :status="service.status"
            /></template>

            <Button variant="outline" as-child
                ><Link :href="showCustomer(customer.id)">Customer</Link></Button
            >
            <Form
                v-if="can.login"
                v-bind="login.form(service.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing">
                    <Spinner v-if="processing" />
                    Open dPanel
                </Button>
            </Form>
            <Form
                v-if="can.restore"
                v-bind="restore.form(service.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    Restore
                </Button>
            </Form>
            <Button
                v-if="can.change_plan"
                variant="outline"
                @click="dialog = 'plan'"
                >Change plan</Button
            >
            <Button v-if="can.move" variant="outline" @click="dialog = 'move'"
                >Move to server</Button
            >
            <Button
                v-if="can.change_owner"
                variant="outline"
                @click="dialog = 'owner'"
                >Change customer</Button
            >
            <Button
                v-if="can.suspend"
                variant="outline"
                @click="dialog = 'suspend'"
                >Suspend</Button
            >
            <Button
                v-if="can.terminate"
                variant="outline"
                class="text-destructive hover:text-destructive dark:text-red-400"
                @click="dialog = 'terminate'"
                >Terminate</Button
            >
        </PageHeader>
        <InputError role="alert" :message="page.props.errors.service" />
        <TransferPanel
            v-if="transfer"
            :key="transfer.id"
            :transfer="transfer"
        />

        <section
            v-if="problems.length"
            class="rounded-xl border border-red-500/30 bg-red-500/5 p-4 text-sm sm:p-6"
            aria-labelledby="problem"
        >
            <div class="flex flex-wrap items-start gap-4">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-red-500/10 text-red-700 dark:text-red-300"
                >
                    <TriangleAlert class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1 basis-52 space-y-3">
                    <h2 id="problem" class="font-medium">
                        The customer paid, but this did not work
                    </h2>
                    <div v-for="problem in problems" :key="problem.id">
                        <p class="text-muted-foreground">
                            {{
                                problem.kind === 'upgrade'
                                    ? `Upgrade to ${problem.plan_name}`
                                    : `New account, ${problem.plan_name}`
                            }}
                        </p>
                        <p class="wrap-anywhere">{{ problem.error }}</p>
                    </div>
                    <p class="text-muted-foreground">
                        Fix the cause first, then try again.
                    </p>
                </div>
                <Form v-bind="retry.form(service.id)" v-slot="{ processing }">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        <RotateCcw v-else aria-hidden="true" />
                        Retry
                    </Button>
                </Form>
            </div>
        </section>

        <p
            v-if="service.status === 'suspended'"
            class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm wrap-anywhere"
        >
            Websites and mail are stopped. The data is kept.
            <template v-if="service.suspend_reason">
                Reason the customer sees: {{ service.suspend_reason }}
            </template>
        </p>
        <p
            v-else-if="service.status === 'terminated'"
            class="rounded-xl border bg-muted/40 p-4 text-sm"
        >
            The account is closed.
            <template v-if="service.delete_after && can.restore">
                dPanel deletes the data after
                {{ formatDateTime(service.delete_after) }}. Until then it can be
                restored.
            </template>
            <template v-else>It cannot be restored.</template>
        </p>

        <PageTabs :tabs="tabs" label="About this hosting">
            <template #overview>
                <div class="grid items-start gap-6 lg:grid-cols-2">
                    <section
                        class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
                    >
                        <h2 class="mb-4 font-medium">Billing</h2>
                        <dl class="space-y-3 text-sm">
                            <div
                                v-for="item in billingDetails"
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
                    <section
                        class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
                    >
                        <h2 class="mb-4 font-medium">Account</h2>
                        <dl class="space-y-3 text-sm">
                            <template v-if="vps">
                                <div
                                    v-for="item in [
                                        [
                                            'VM',
                                            vps.vm_id
                                                ? `${vps.vm_id} on ${vps.node}`
                                                : 'None',
                                        ],
                                        [
                                            'IP address',
                                            vps.ip_address ?? 'None',
                                        ],
                                        ['Host name', vps.hostname ?? '–'],
                                        ['Operating system', vps.os ?? '–'],
                                    ]"
                                    :key="item[0]"
                                    class="flex justify-between gap-6"
                                >
                                    <dt class="shrink-0 text-muted-foreground">
                                        {{ item[0] }}
                                    </dt>
                                    <dd
                                        class="text-right font-mono wrap-anywhere"
                                    >
                                        {{ item[1] }}
                                    </dd>
                                </div>
                            </template>
                            <div class="flex justify-between gap-6">
                                <dt class="shrink-0 text-muted-foreground">
                                    Server
                                </dt>
                                <dd class="text-right wrap-anywhere">
                                    <Link
                                        v-if="server"
                                        :href="showServer(server.id)"
                                        :class="textLink"
                                        >{{ server.name }}</Link
                                    >
                                    <template v-else>Removed</template>
                                </dd>
                            </div>
                            <div
                                v-for="item in accountDetails"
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
                </div>
                <ServiceUsage :usage="usage" />
            </template>
            <template #invoices>
                <section
                    class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
                >
                    <h2 class="mb-4 font-medium">Invoices</h2>
                    <p
                        v-if="!invoices.length"
                        class="text-sm text-muted-foreground"
                    >
                        No invoices for this service.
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
                                    :class="[textLink, 'wrap-anywhere']"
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
                <section
                    class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
                >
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

    <Dialog :open="dialog === 'plan'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Change plan</DialogTitle>
            <DialogDescription>
                The new limits count at once. No invoice is made: the new price
                counts from the next cycle.
            </DialogDescription>
            <p v-if="has_open_upgrade" class="text-sm">
                The customer has an upgrade that is not finished. If it is not
                paid, cancel its invoice first. If it is paid, it must be done
                before you can change the plan.
            </p>
            <p v-else-if="!plans.length" class="text-sm">
                There is no other plan on this server with a price for
                {{ service.currency }}, {{ cycleLabels[service.cycle] }}.
            </p>
            <Form
                v-else
                v-bind="changePlan.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="plan_id">New plan</Label>
                    <select
                        id="plan_id"
                        name="plan_id"
                        required
                        :class="control"
                    >
                        <option value="">Choose a plan</option>
                        <option
                            v-for="item in plans"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }},
                            {{ formatMoney(item.amount, service.currency) }}
                        </option>
                    </select>
                    <p class="text-sm text-muted-foreground">
                        Now {{ service.plan_name }},
                        {{ formatMoney(service.amount, service.currency) }} ({{
                            cycleLabels[service.cycle]
                        }})
                    </p>
                    <InputError :message="errors.plan_id ?? errors.service" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Change plan
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'move'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Move to another server</DialogTitle>
            <DialogDescription>
                Every website is copied with its database, its DNS records and
                its mail. The hosting keeps working on
                {{ server?.name }} until you have checked the copy and confirmed
                it.
            </DialogDescription>
            <p v-if="!targets.length" class="text-sm">
                No other active dPanel server has the package
                {{ service.package_slug }}. Add that server to the plan, or give
                the plan its own limits.
            </p>
            <Form
                v-else
                v-bind="startTransfer.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="server_id">New server</Label>
                    <select
                        id="server_id"
                        name="server_id"
                        required
                        :class="control"
                    >
                        <option value="">Choose a server</option>
                        <option
                            v-for="item in targets"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                    <InputError :message="errors.server_id ?? errors.service" />
                </div>
                <div
                    class="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm"
                >
                    <p class="font-medium">dPanel does not copy</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <li>FTP accounts, cron jobs and SSL certificates</li>
                        <li>Node, Python and Docker apps</li>
                    </ul>
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Start copying
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'owner'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Give to another customer</DialogTitle>
            <DialogDescription>
                {{ customer.name }} can no longer open this hosting. The paid
                time goes to the new customer, who also gets the next invoice.
                An unpaid invoice for it is cancelled.
            </DialogDescription>
            <Form
                v-bind="changeOwner.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="email">Email of the new customer</Label>
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        maxlength="255"
                        autocomplete="off"
                        required
                    />
                    <p class="text-sm text-muted-foreground">
                        They need an account here already.
                    </p>
                    <InputError :message="errors.email ?? errors.service" />
                </div>
                <div class="grid gap-2">
                    <Label for="owner_note">Note (optional)</Label>
                    <Input id="owner_note" name="note" maxlength="255" />
                    <p class="text-sm text-muted-foreground">
                        Kept in the history.
                    </p>
                    <InputError :message="errors.note" />
                </div>
                <p
                    class="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm"
                >
                    <template v-if="vps">
                        The root password stays the same, and the old customer
                        knows it. The new customer must change it.
                    </template>
                    <template v-else>
                        Passwords stay the same, also one the old customer set
                        in dPanel. Reset that one in dPanel; the new customer
                        must change those of mailboxes, databases and FTP.
                    </template>
                    Domains are not given along.
                </p>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Change customer
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'suspend'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Suspend this service?</DialogTitle>
            <DialogDescription>
                The customer's websites and mail stop now. All data is kept, and
                you can restore the service later.
            </DialogDescription>
            <Form
                v-bind="suspend.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="reason">Reason (optional)</Label>
                    <Input id="reason" name="reason" maxlength="255" />
                    <p class="text-sm text-muted-foreground">
                        The customer sees this.
                    </p>
                    <InputError :message="errors.reason ?? errors.service" />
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
                        Suspend
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'terminate'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Terminate this service?</DialogTitle>
            <DialogDescription>
                The account is closed now: websites and mail stop. dPanel
                deletes the data after 30 days. Until then you can restore it.
            </DialogDescription>
            <Form
                v-bind="terminate.form(service.id)"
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
                    <InputError :message="errors.note ?? errors.service" />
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
                        Terminate
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
