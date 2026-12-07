<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import ProxmoxSetup from '@/components/admin/ProxmoxSetup.vue';
import Heading from '@/components/Heading.vue';
import ServerStatusBadge from '@/components/ServerStatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatDateTime, formatPercent, formatStorage } from '@/lib/format';
import { edit, index } from '@/routes/admin/servers';
import type { ServerPackage } from '@/types/plan';
import type {
    IpAddressRow,
    OsTemplate,
    Server,
    ServerCheck,
} from '@/types/server';

const props = defineProps<{
    server: Server;
    checks: ServerCheck[];
    packages: ServerPackage[];
    packages_synced_at: string | null;
    ip_addresses: IpAddressRow[];
    templates: OsTemplate[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

const metrics = computed(() => props.server.latest_check?.metrics ?? null);
const figures = computed(() => [
    {
        label: 'CPU load',
        value: formatPercent(metrics.value?.cpu_load_percent ?? undefined, 100),
    },
    {
        label: 'Memory',
        value: formatPercent(
            metrics.value?.memory?.used_mb,
            metrics.value?.memory?.total_mb,
        ),
    },
    {
        label: 'Disk',
        value: formatPercent(
            metrics.value?.disk?.used_gb,
            metrics.value?.disk?.total_gb,
        ),
    },
    props.server.type === 'proxmox'
        ? {
              label: 'Free IP addresses',
              value: String(
                  props.ip_addresses.filter((item) => item.service_id === null)
                      .length,
              ),
          }
        : { label: 'dPanel version', value: metrics.value?.version || '–' },
]);
</script>

<template>
    <Head :title="server.name" />

    <div class="space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Heading
                    variant="small"
                    :title="server.name"
                    :description="server.url"
                />
                <div class="mt-2 flex items-center gap-3 text-sm">
                    <ServerStatusBadge :status="server.status" />
                    <span
                        class="rounded-full border px-2 py-0.5 text-xs font-semibold"
                        >{{
                            server.type === 'proxmox' ? 'Proxmox VE' : 'dPanel'
                        }}</span
                    >
                    <span class="text-muted-foreground"
                        >since
                        {{ formatDateTime(server.status_changed_at) }}</span
                    >
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Form
                    v-if="server.is_active"
                    v-bind="ServerController.check.form(server.id)"
                    v-slot="{ processing }"
                >
                    <Button type="submit" :disabled="processing">{{
                        processing ? 'Checking…' : 'Check now'
                    }}</Button>
                </Form>
                <Button variant="outline" as-child>
                    <Link :href="edit(server.id)">Edit</Link>
                </Button>
                <Dialog>
                    <DialogTrigger as-child>
                        <Button variant="destructive">Remove</Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Remove {{ server.name }}?</DialogTitle>
                        <DialogDescription>
                            Its credentials and check history are deleted here.
                            Nothing changes on the server itself.
                        </DialogDescription>
                        <Form
                            v-bind="ServerController.destroy.form(server.id)"
                            v-slot="{ processing }"
                        >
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
                                    >Remove server</Button
                                >
                            </DialogFooter>
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>

        <ul
            v-if="server.latest_check?.problems.length"
            class="space-y-1 rounded-lg border border-amber-600/30 bg-amber-600/10 p-4 text-sm"
        >
            <li
                v-for="problem in server.latest_check.problems"
                :key="problem"
                class="break-words"
            >
                {{ problem }}
            </li>
        </ul>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="figure in figures"
                :key="figure.label"
                class="rounded-2xl border bg-card p-4 shadow-sm"
            >
                <dt class="text-sm text-muted-foreground">
                    {{ figure.label }}
                </dt>
                <dd class="mt-1 text-2xl font-semibold">{{ figure.value }}</dd>
            </div>
        </dl>

        <section v-if="metrics?.services">
            <h3 class="mb-2 font-medium">Services</h3>
            <ul class="flex flex-wrap gap-2 text-sm">
                <li
                    v-for="(state, name) in metrics.services"
                    :key="name"
                    class="rounded-md border px-3 py-1"
                >
                    {{ name }}:
                    <span
                        :class="
                            state === 'down'
                                ? 'font-medium text-red-700 dark:text-red-400'
                                : 'text-muted-foreground'
                        "
                        >{{ state }}</span
                    >
                </li>
            </ul>
        </section>

        <ProxmoxSetup
            v-if="server.type === 'proxmox'"
            :server-id="server.id"
            :packages="packages"
            :ip-addresses="ip_addresses"
            :templates="templates"
        />

        <section v-else>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-medium">Packages</h3>
                    <p class="text-sm text-muted-foreground">
                        Last synced: {{ formatDateTime(packages_synced_at) }}
                    </p>
                </div>
                <Form
                    v-bind="ServerController.syncPackages.form(server.id)"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="outline"
                        size="sm"
                        :disabled="processing"
                        >{{ processing ? 'Syncing…' : 'Sync packages' }}</Button
                    >
                </Form>
            </div>
            <ul v-if="packages.length" class="divide-y rounded-lg border">
                <li
                    v-for="item in packages"
                    :key="item.id"
                    class="flex flex-wrap justify-between gap-2 p-3 text-sm"
                >
                    <span class="font-medium">{{ item.name }}</span>
                    <span class="text-muted-foreground"
                        >{{ formatStorage(item.storage_mb) }},
                        {{ item.websites }} websites,
                        {{ item.databases }} databases,
                        {{ item.mailboxes }} mailboxes,
                        {{
                            item.bandwidth_gb
                                ? `${item.bandwidth_gb} GB`
                                : 'unlimited'
                        }}
                        bandwidth</span
                    >
                </li>
            </ul>
            <p
                v-else
                class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
            >
                No packages found. Create them in dPanel, then sync.
            </p>
        </section>

        <section>
            <h3 class="mb-2 font-medium">Last checks</h3>
            <p v-if="!checks.length" class="text-sm text-muted-foreground">
                Not checked yet.
            </p>
            <div
                v-else
                class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Time</th>
                            <th class="p-3 font-medium">Result</th>
                            <th class="p-3 font-medium">Response</th>
                            <th class="p-3 font-medium">Problems</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="check in checks"
                            :key="check.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3 whitespace-nowrap">
                                {{ formatDateTime(check.created_at) }}
                            </td>
                            <td class="p-3">
                                <ServerStatusBadge :status="check.status" />
                            </td>
                            <td class="p-3">
                                {{
                                    check.response_ms === null
                                        ? '–'
                                        : `${check.response_ms} ms`
                                }}
                            </td>
                            <td class="p-3">
                                {{ check.problems.join(' ') || '–' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
