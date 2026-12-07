<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import { actionLabel, formatDateTime } from '@/lib/format';
import { index } from '@/routes/admin/activity';
import { show } from '@/routes/admin/customers';
import { useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import type { Paginated } from '@/types/billing';

const props = defineProps<{
    logs: Paginated<{
        id: number;
        action: string;
        subject: string | null;
        ip: string | null;
        user: { id: number; name: string; email: string } | null;
        impersonator: string | null;
        created_at: string;
    }>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Activity', href: index() }] },
});

const { isLoading, change, type } = useListQuery(index.url(), () => props.list);

const filters = [
    { value: '', label: 'All' },
    { value: 'changes', label: 'Changes' },
    { value: 'logins', label: 'Logins' },
    { value: 'failed', label: 'Failed logins' },
];
</script>

<template>
    <Head title="Activity" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Activity"
            description="Logins, and every change by administrators and staff. Kept for a year."
        />
        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Name, email, action or IP"
                :is-loading="isLoading"
                @filter="change({ filter: $event })"
                @search="type"
            />
            <div
                class="overflow-x-auto transition-opacity"
                :class="{ 'opacity-60': isLoading }"
                :aria-busy="isLoading"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">When</th>
                            <th class="p-3 font-medium">Who</th>
                            <th class="p-3 font-medium">What</th>
                            <th class="hidden p-3 font-medium md:table-cell">
                                IP address
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="log in logs.data"
                            :key="log.id"
                            class="border-b align-top last:border-0"
                        >
                            <td class="p-3 whitespace-nowrap">
                                {{ formatDateTime(log.created_at) }}
                            </td>
                            <td class="p-3 wrap-anywhere">
                                <Link
                                    v-if="log.user"
                                    :href="show(log.user.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ log.user.name }}</Link
                                >
                                <template v-else>Removed</template>
                                <div
                                    v-if="log.impersonator"
                                    class="text-xs text-muted-foreground"
                                >
                                    by {{ log.impersonator }}
                                </div>
                            </td>
                            <td class="p-3 wrap-anywhere">
                                {{ actionLabel(log.action) }}
                                <div
                                    v-if="log.subject"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ log.subject }}
                                </div>
                            </td>
                            <td class="hidden p-3 md:table-cell">
                                {{ log.ip }}
                            </td>
                        </tr>
                        <tr v-if="!logs.data.length">
                            <td
                                colspan="6"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="logs" />
    </div>
</template>
