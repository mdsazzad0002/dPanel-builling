<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/admin/customers';
import type { User } from '@/types';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import type { Paginated } from '@/types/billing';

const props = defineProps<{
    customers: Paginated<{
        id: number;
        name: string;
        email: string;
        role: User['role'];
        services_count: number;
        domains_count: number;
        unpaid_count: number;
        created_at: string;
    }>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All customers', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'client', label: 'Customers' },
    { value: 'staff', label: 'Staff' },
    { value: 'admin', label: 'Administrators' },
];
</script>

<template>
    <Head title="All customers" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading title="All customers" description="Everyone with an account" />
        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Name, email, phone or company"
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
                                >Name</SortHeader
                            >
                            <th
                                class="hidden p-3 text-right font-medium md:table-cell"
                            >
                                Hosting
                            </th>
                            <th
                                class="hidden p-3 text-right font-medium md:table-cell"
                            >
                                Domains
                            </th>
                            <th class="p-3 text-right font-medium">
                                Unpaid invoices
                            </th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Since</SortHeader
                            >
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="customer in customers.data"
                            :key="customer.id"
                            class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(customer.id))"
                        >
                            <td class="p-3 wrap-anywhere">
                                <span class="flex flex-wrap items-center gap-2"
                                    ><Link
                                        :href="show(customer.id)"
                                        class="font-medium underline-offset-4 hover:underline"
                                        >{{ customer.name }}</Link
                                    >
                                    <StatusPill
                                        v-if="customer.role !== 'client'"
                                        tone="sky"
                                        >{{
                                            customer.role === 'admin'
                                                ? 'Administrator'
                                                : 'Staff'
                                        }}</StatusPill
                                    ></span
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ customer.email }}
                                </div>
                            </td>
                            <td
                                class="hidden p-3 text-right tabular-nums md:table-cell"
                            >
                                {{ customer.services_count }}
                            </td>
                            <td
                                class="hidden p-3 text-right tabular-nums md:table-cell"
                            >
                                {{ customer.domains_count }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ customer.unpaid_count }}
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap sm:table-cell"
                            >
                                {{ formatDate(customer.created_at) }}
                            </td>
                        </tr>
                        <tr v-if="!customers.data.length">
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
        <PageLinks :page="customers" />
    </div>
</template>
