<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import TransferStatusBadge from '@/components/TransferStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/servers';
import { move, store } from '@/routes/admin/servers/revoke';
import { show as showService } from '@/routes/admin/services';
import type { ServiceRow } from '@/types/service';
import type { TransferStatus } from '@/types/transfer';

const props = defineProps<{
    server: {
        id: number;
        name: string;
        is_active: boolean;
        type: 'dpanel' | 'proxmox';
    };
    /** Everything that is not closed. */
    services: (ServiceRow & {
        customer: { name: string; email: string };
        transfer: TransferStatus | null;
    })[];
    movable: number;
    targets: { id: number; name: string }[];
    open_orders: number;
    /** Hosting that moves to this server. */
    arriving: number;
    /** Accounts nobody uses that still exist on the server. */
    closed: number;
    can_remove: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

const page = usePage();
const problems = computed(
    () => (page.flash.problems as string[] | undefined) ?? [],
);
const isVps = computed(() => props.server.type === 'proxmox');

const card = 'rounded-2xl border bg-card p-4 shadow-sm sm:p-6';
const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="`Revoke ${server.name}`" />

    <div
        class="mx-auto w-full max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="`Revoke ${server.name}`"
            description="Take this server out of use in three steps. You can stop after each one."
        >
            <Button variant="outline" as-child>
                <Link :href="ServerController.show(server.id)"
                    >Back to server</Link
                >
            </Button>
        </PageHeader>

        <section :class="card" aria-labelledby="step-orders">
            <h2 id="step-orders" class="font-medium">1. Stop new orders</h2>
            <template v-if="server.is_active">
                <p class="mt-1 mb-4 text-sm text-muted-foreground">
                    Hosting that is on it keeps working. Its health checks stop
                    too.
                </p>
                <Form v-bind="store.form(server.id)" v-slot="{ processing }">
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Stop new orders
                    </Button>
                </Form>
            </template>
            <p v-else class="mt-1 text-sm text-muted-foreground">
                Done: this server gets no new orders. To use it again, make it
                active on its edit page.
            </p>
        </section>

        <section :class="card" aria-labelledby="step-move">
            <h2 id="step-move" class="font-medium">2. Move the hosting</h2>
            <p
                v-if="!services.length"
                class="mt-1 text-sm text-muted-foreground"
            >
                No customer has hosting on this server.
            </p>
            <template v-else>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">
                    <template v-if="isVps">
                        Virtual servers cannot be moved from here. Wait until
                        they are closed, or close them yourself.
                    </template>
                    <template v-else>
                        Only active hosting can be moved. After the copy you
                        check and confirm each one on its own page. Mailboxes,
                        DNS records added by hand, FTP accounts and cron jobs
                        are not copied.
                    </template>
                </p>
                <Form
                    v-if="!server.is_active && movable && targets.length"
                    v-bind="move.form(server.id)"
                    class="mb-4"
                    v-slot="{ errors, processing }"
                >
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="grid flex-1 basis-52 gap-2">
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
                        </div>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Copy all {{ movable }}
                        </Button>
                    </div>
                    <InputError class="mt-2" :message="errors.server_id" />
                </Form>
                <p
                    v-else-if="!isVps && movable"
                    class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm"
                >
                    {{
                        server.is_active
                            ? 'Stop new orders first.'
                            : 'There is no other active dPanel server to move it to.'
                    }}
                </p>
                <div
                    v-if="problems.length"
                    role="alert"
                    class="mb-4 rounded-lg border border-red-500/30 bg-red-500/5 p-3 text-sm"
                >
                    <p class="font-medium">These could not be started</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5 wrap-anywhere">
                        <li v-for="problem in problems" :key="problem">
                            {{ problem }}
                        </li>
                    </ul>
                </div>
                <ul class="divide-y border-t text-sm">
                    <li
                        v-for="service in services"
                        :key="service.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 last:pb-0"
                    >
                        <div class="min-w-0 wrap-anywhere">
                            <Link
                                :href="showService(service.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ service.plan_name }}</Link
                            >
                            <div class="text-xs text-muted-foreground">
                                {{ service.customer.name }},
                                {{ service.customer.email }}
                            </div>
                        </div>
                        <TransferStatusBadge
                            v-if="service.transfer"
                            :status="service.transfer"
                        />
                        <ServiceStatusBadge v-else :status="service.status" />
                    </li>
                </ul>
            </template>
        </section>

        <section :class="card" aria-labelledby="step-remove">
            <h2 id="step-remove" class="font-medium">3. Remove the server</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Its credentials and check history are deleted here. Nothing
                changes on the server itself, so also delete the API token
                there.
            </p>
            <ul
                v-if="!can_remove"
                class="mt-4 list-disc space-y-1 pl-5 text-sm"
            >
                <li v-if="services.length">
                    Hosting still on it: {{ services.length }}.
                </li>
                <li v-if="open_orders">
                    Open orders for this server: {{ open_orders }}. Cancel their
                    invoices, or wait until they are paid and move them.
                </li>
                <li v-if="arriving">
                    Hosting that is moving to it: {{ arriving }}. Cancel those
                    moves first.
                </li>
            </ul>
            <Form
                v-else
                v-bind="ServerController.destroy.form(server.id)"
                class="mt-4 space-y-4"
                v-slot="{ processing }"
            >
                <Label
                    v-if="closed"
                    class="flex items-start gap-2 leading-normal"
                    for="forget_closed"
                >
                    <Checkbox
                        id="forget_closed"
                        name="forget_closed"
                        value="1"
                        class="mt-0.5"
                    />
                    {{ closed }} closed
                    {{ closed === 1 ? 'account is' : 'accounts are' }} still on
                    the server. I do not need to restore or delete
                    {{ closed === 1 ? 'it' : 'them' }} from here.
                </Label>
                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    Remove server
                </Button>
            </Form>
        </section>
    </div>
</template>
