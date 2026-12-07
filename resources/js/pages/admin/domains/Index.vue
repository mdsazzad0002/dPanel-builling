<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Globe, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/admin/domains';
import type { Paginated } from '@/types/billing';
import type { DomainRow } from '@/types/domain';

const props = defineProps<{
    domains: Paginated<
        DomainRow & {
            customer: { name: string; email: string };
            registrar: string;
            needs_attention: boolean;
        }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All domains', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'attention', label: 'Needs attention' },
    { value: 'pending', label: 'Being registered' },
    { value: 'transferring', label: 'Being transferred' },
    { value: 'active', label: 'Active' },
    { value: 'expired', label: 'Expired' },
    { value: 'closed', label: 'Closed' },
];
</script>

<template>
    <Head title="All domains" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All domains"
            description="Every domain that customers have with us"
        />

        <div
            v-if="!counts['']"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center"
        >
            <span
                class="mb-4 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <Globe class="size-5" aria-hidden="true" />
            </span>
            <p class="font-medium">No domains yet</p>
            <p class="mt-1 text-sm text-muted-foreground">
                A domain comes here when a customer pays for it.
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
                placeholder="Domain, name or email"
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
                                column="name"
                                :list="list"
                                @sort="sortBy"
                                >Domain</SortHeader
                            >
                            <th class="hidden p-3 font-medium md:table-cell">
                                Customer
                            </th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="hidden p-3 font-medium lg:table-cell">
                                Registrar
                            </th>
                            <SortHeader
                                class="hidden lg:table-cell"
                                column="expires_at"
                                :list="list"
                                @sort="sortBy"
                                >Ends</SortHeader
                            >
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="domain in domains.data"
                            :key="domain.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(domain.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(domain.id)"
                                    class="font-medium wrap-anywhere underline-offset-4 hover:underline"
                                    >{{ domain.name }}</Link
                                >
                                <div
                                    v-if="domain.expires_at"
                                    class="text-xs text-muted-foreground lg:hidden"
                                >
                                    {{
                                        domain.status === 'expired'
                                            ? 'Ended'
                                            : 'Ends'
                                    }}
                                    {{ formatDate(domain.expires_at) }}
                                </div>
                                <div
                                    class="mt-1 text-xs wrap-anywhere text-muted-foreground md:hidden"
                                >
                                    {{ domain.customer.name }},
                                    {{ domain.customer.email }}
                                </div>
                            </td>
                            <td class="hidden p-3 wrap-anywhere md:table-cell">
                                {{ domain.customer.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ domain.customer.email }}
                                </div>
                            </td>
                            <td class="p-3">
                                <DomainStatusBadge :status="domain.status" />
                                <div
                                    v-if="domain.needs_attention"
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
                                {{ domain.registrar }}
                            </td>
                            <td class="hidden p-3 lg:table-cell">
                                {{ formatDate(domain.expires_at) }}
                            </td>
                        </tr>
                        <tr v-if="!domains.data.length">
                            <td
                                colspan="5"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="domains" />
    </div>
</template>
