<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Server, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/admin/services';
import type { Paginated } from '@/types/billing';
import type { ServiceRow } from '@/types/service';

const props = defineProps<{
    services: Paginated<
        ServiceRow & {
            customer: { name: string; email: string };
            server: string | null;
            needs_attention: boolean;
        }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All hosting', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'attention', label: 'Needs attention' },
    { value: 'terminate', label: 'To terminate' },
    { value: 'pending', label: 'Being set up' },
    { value: 'failed', label: 'Failed' },
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'terminated', label: 'Closed' },
];
</script>

<template>
    <Head title="All hosting" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All hosting"
            description="Every customer's hosting account"
        />

        <div
            v-if="!counts['']"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center"
        >
            <span
                class="mb-4 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <Server class="size-5" aria-hidden="true" />
            </span>
            <p class="font-medium">No services yet</p>
            <p class="mt-1 text-sm text-muted-foreground">
                A service is made here when a customer pays for a plan.
            </p>
        </div>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Name, email or plan"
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
                            <SortHeader
                                column="plan_name"
                                :list="list"
                                @sort="sortBy"
                                >Service</SortHeader
                            >
                            <th class="hidden p-3 font-medium md:table-cell">
                                Customer
                            </th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="hidden p-3 font-medium lg:table-cell">
                                Server
                            </th>
                            <SortHeader
                                class="hidden lg:table-cell"
                                column="next_due_at"
                                :list="list"
                                @sort="sortBy"
                                >Next due</SortHeader
                            >
                            <th
                                class="hidden p-3 text-right font-medium sm:table-cell"
                            >
                                Price
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="service in services.data"
                            :key="service.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(service.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(service.id)"
                                    class="font-medium wrap-anywhere underline-offset-4 hover:underline"
                                    >{{ service.plan_name }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ formatDate(service.created_at) }}
                                </div>
                                <div
                                    class="mt-1 text-xs wrap-anywhere text-muted-foreground md:hidden"
                                >
                                    {{ service.customer.name }},
                                    {{ service.customer.email }}
                                </div>
                            </td>
                            <td class="hidden p-3 wrap-anywhere md:table-cell">
                                {{ service.customer.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ service.customer.email }}
                                </div>
                            </td>
                            <td class="p-3">
                                <ServiceStatusBadge :status="service.status" />
                                <div
                                    v-if="service.needs_attention"
                                    class="mt-1.5 flex items-center gap-1 text-xs text-red-700 dark:text-red-300"
                                >
                                    <TriangleAlert
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Needs attention
                                </div>
                            </td>
                            <td class="hidden p-3 wrap-anywhere lg:table-cell">
                                {{ service.server ?? 'Removed' }}
                            </td>
                            <td class="hidden p-3 lg:table-cell">
                                {{ formatDate(service.next_due_at) }}
                            </td>
                            <td
                                class="hidden p-3 text-right tabular-nums sm:table-cell"
                            >
                                {{
                                    formatMoney(
                                        service.amount,
                                        service.currency,
                                    )
                                }}
                                <div class="text-xs text-muted-foreground">
                                    {{ cycleLabels[service.cycle] }}
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!services.data.length">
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
        <PageLinks :page="services" />
    </div>
</template>
