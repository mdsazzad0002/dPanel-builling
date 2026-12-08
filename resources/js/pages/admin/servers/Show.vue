<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import ProxmoxSetup from '@/components/admin/ProxmoxSetup.vue';
import ServerUsage from '@/components/admin/ServerUsage.vue';
import ServerStatusBadge from '@/components/ServerStatusBadge.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatPercent, formatStorage } from '@/lib/format';
import { edit, index } from '@/routes/admin/servers';
import { show as revoke } from '@/routes/admin/servers/revoke';
import { show as sync } from '@/routes/admin/servers/sync';
import type { ServerPackage } from '@/types/plan';
import type { ServerUsage as ServerUsageData } from '@/types/usage';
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
    usage?: ServerUsageData | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

const tabs = computed(() => [
    { key: 'overview', label: 'Overview' },
    ...(props.server.type === 'proxmox'
        ? []
        : [{ key: 'usage', label: 'Customer usage' }]),
    {
        key: 'packages',
        label:
            props.server.type === 'proxmox'
                ? 'Packages and addresses'
                : 'Packages',
    },
]);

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

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="server.name"
            :description="`${server.type === 'proxmox' ? 'Proxmox VE' : 'dPanel'} · ${server.url}`"
        >
            <template #status
                ><ServerStatusBadge :status="server.status"
            /></template>

            <Form
                v-if="server.is_active"
                v-bind="ServerController.check.form(server.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing">{{
                    processing ? 'Checking…' : 'Check now'
                }}</Button>
            </Form>
            <Button v-if="server.type === 'dpanel'" variant="outline" as-child>
                <Link :href="sync(server.id)">Sync with panel</Link>
            </Button>
            <Button variant="outline" as-child>
                <Link :href="edit(server.id)">Edit</Link>
            </Button>
            <Button
                variant="outline"
                class="text-destructive hover:text-destructive dark:text-red-400"
                as-child
            >
                <Link :href="revoke(server.id)">Revoke</Link>
            </Button>
        </PageHeader>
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
        <PageTabs :tabs="tabs" label="About this server">
            <template #overview>
                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="figure in figures"
                        :key="figure.label"
                        class="rounded-2xl border bg-card p-4 shadow-sm"
                    >
                        <dt class="text-sm text-muted-foreground">
                            {{ figure.label }}
                        </dt>
                        <dd class="mt-1 text-2xl font-semibold">
                            {{ figure.value }}
                        </dd>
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
                <section>
                    <h2 class="mb-3 font-semibold">Last checks</h2>
                    <p
                        v-if="!checks.length"
                        class="text-sm text-muted-foreground"
                    >
                        Not checked yet.
                    </p>
                    <div
                        v-else
                        class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
                    >
                        <table class="w-full text-left text-sm">
                            <thead
                                class="border-b bg-muted/30 text-muted-foreground"
                            >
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
                                        <ServerStatusBadge
                                            :status="check.status"
                                        />
                                    </td>
                                    <td class="p-3">
                                        {{
                                            check.response_ms === null
                                                ? '–'
                                                : `${check.response_ms} ms`
                                        }}
                                    </td>
                                    <td class="p-3 wrap-anywhere">
                                        {{ check.problems.join(' ') || '–' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
            <template #usage><ServerUsage :usage="usage" /></template>
            <template #packages>
                <ProxmoxSetup
                    v-if="server.type === 'proxmox'"
                    :server-id="server.id"
                    :packages="packages"
                    :ip-addresses="ip_addresses"
                    :templates="templates"
                />
                <section
                    v-else
                    class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/30 px-4 py-3"
                    >
                        <p class="text-sm text-muted-foreground">
                            Last synced:
                            {{ formatDateTime(packages_synced_at) }}
                        </p>
                        <Form
                            v-bind="
                                ServerController.syncPackages.form(server.id)
                            "
                            v-slot="{ processing }"
                        >
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                :disabled="processing"
                                >{{
                                    processing ? 'Syncing…' : 'Sync packages'
                                }}</Button
                            >
                        </Form>
                    </div>
                    <p
                        v-if="!packages.length"
                        class="p-10 text-center text-sm text-muted-foreground"
                    >
                        No packages found. Add a plan with its own limits; it is
                        sent to the servers you choose there.
                    </p>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b text-muted-foreground">
                                <tr>
                                    <th class="p-3 font-medium">Package</th>
                                    <th class="p-3 text-right font-medium">
                                        Storage
                                    </th>
                                    <th class="p-3 text-right font-medium">
                                        Websites
                                    </th>
                                    <th class="p-3 text-right font-medium">
                                        Databases
                                    </th>
                                    <th class="p-3 text-right font-medium">
                                        Mailboxes
                                    </th>
                                    <th class="p-3 text-right font-medium">
                                        Bandwidth
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in packages"
                                    :key="item.id"
                                    class="border-b tabular-nums last:border-0"
                                >
                                    <td class="p-3 font-medium">
                                        {{ item.name }}
                                    </td>
                                    <td class="p-3 text-right">
                                        {{ formatStorage(item.storage_mb) }}
                                    </td>
                                    <td class="p-3 text-right">
                                        {{ item.websites }}
                                    </td>
                                    <td class="p-3 text-right">
                                        {{ item.databases }}
                                    </td>
                                    <td class="p-3 text-right">
                                        {{ item.mailboxes }}
                                    </td>
                                    <td class="p-3 text-right">
                                        {{
                                            item.bandwidth_gb
                                                ? `${item.bandwidth_gb} GB`
                                                : 'Unlimited'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </PageTabs>
    </div>
</template>
