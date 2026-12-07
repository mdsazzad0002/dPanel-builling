<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ServerStatusBadge from '@/components/ServerStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useListQuery';
import { formatDateTime, formatPercent } from '@/lib/format';
import { create, index, show } from '@/routes/admin/servers';
import type { Server } from '@/types/server';

defineProps<{ servers: Server[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});
</script>

<template>
    <Head title="Servers" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Servers"
                description="The dPanel servers that host your customers"
            />
            <Button as-child>
                <Link :href="create()"><Plus /> Add server</Link>
            </Button>
        </div>

        <p
            v-if="!servers.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No servers yet. Add your first dPanel server to start monitoring it.
        </p>

        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/30 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Server</th>
                        <th class="p-3 font-medium">Status</th>
                        <th class="p-3 font-medium">CPU load</th>
                        <th class="p-3 font-medium">Memory</th>
                        <th class="p-3 font-medium">Disk</th>
                        <th class="p-3 font-medium">Response</th>
                        <th class="p-3 font-medium">Last check</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="server in servers"
                        :key="server.id"
                        class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                        @click="openRow($event, show.url(server.id))"
                    >
                        <td class="p-3">
                            <Link
                                :href="show(server.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ server.name }}</Link
                            >
                            <div class="text-xs text-muted-foreground">
                                {{ server.url }}
                            </div>
                        </td>
                        <td class="p-3">
                            <span
                                v-if="!server.is_active"
                                class="text-muted-foreground"
                                >Checks off</span
                            >
                            <ServerStatusBadge v-else :status="server.status" />
                        </td>
                        <td class="p-3">
                            {{
                                formatPercent(
                                    server.latest_check?.metrics
                                        ?.cpu_load_percent ?? undefined,
                                    100,
                                )
                            }}
                        </td>
                        <td class="p-3">
                            {{
                                formatPercent(
                                    server.latest_check?.metrics?.memory
                                        ?.used_mb,
                                    server.latest_check?.metrics?.memory
                                        ?.total_mb,
                                )
                            }}
                        </td>
                        <td class="p-3">
                            {{
                                formatPercent(
                                    server.latest_check?.metrics?.disk?.used_gb,
                                    server.latest_check?.metrics?.disk
                                        ?.total_gb,
                                )
                            }}
                        </td>
                        <td class="p-3">
                            {{
                                server.latest_check?.response_ms == null
                                    ? '–'
                                    : `${server.latest_check.response_ms} ms`
                            }}
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            {{ formatDateTime(server.last_checked_at) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
