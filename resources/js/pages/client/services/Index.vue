<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus, Server } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import ServiceActions from '@/components/ServiceActions.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { home } from '@/routes';
import { index, show } from '@/routes/services';
import type { Paginated } from '@/types/billing';
import type { CustomerServiceRow } from '@/types/service';

const props = defineProps<{
    services: Paginated<CustomerServiceRow>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Hosting', href: index() }] },
});
const page = usePage();
const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'pending', label: 'Being set up' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'terminated', label: 'Closed' },
];
</script>

<template>
    <Head title="Hosting" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading title="Hosting" description="Your hosting plans" />
            <Button v-if="counts['']" class="mb-8" as-child>
                <Link :href="home()"
                    ><Plus aria-hidden="true" /> Order hosting</Link
                >
            </Button>
        </div>

        <p
            v-if="page.props.errors.service"
            role="alert"
            class="mb-4 rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm"
        >
            {{ page.props.errors.service }}
        </p>

        <div
            v-if="!counts['']"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-16 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Server class="size-6" aria-hidden="true" />
            </span>
            <h3 class="mt-4 font-medium">No hosting yet</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Choose a plan for your website. It appears here once it is paid.
            </p>
            <Button class="mt-6" as-child>
                <Link :href="home()">See the plans</Link>
            </Button>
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
                placeholder="Search your hosting"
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
                                >Plan</SortHeader
                            >
                            <th class="hidden p-3 font-medium sm:table-cell">
                                Price
                            </th>
                            <SortHeader
                                column="next_due_at"
                                class="hidden sm:table-cell"
                                :list="list"
                                @sort="sortBy"
                                >Next due date</SortHeader
                            >
                            <th class="p-3 font-medium">Status</th>
                            <th class="p-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="service in services.data"
                            :key="service.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(service.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(service.id)"
                                    class="flex items-center gap-3 font-medium underline-offset-4 hover:underline"
                                    ><span
                                        class="hidden size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary sm:flex"
                                        ><Server
                                            class="size-4.5"
                                            aria-hidden="true" /></span
                                    >{{ service.plan_name }}</Link
                                >
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap tabular-nums sm:table-cell"
                            >
                                {{
                                    formatMoney(
                                        service.amount,
                                        service.currency,
                                    )
                                }}<span
                                    class="block text-xs text-muted-foreground"
                                    >{{ cycleLabels[service.cycle] }}</span
                                >
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap tabular-nums sm:table-cell"
                            >
                                {{
                                    service.status === 'terminated'
                                        ? '–'
                                        : formatDate(service.next_due_at)
                                }}
                            </td>
                            <td class="p-3">
                                <ServiceStatusBadge
                                    :status="service.status"
                                    for-customer
                                />
                            </td>
                            <td class="p-3">
                                <ServiceActions :service="service" />
                            </td>
                        </tr>
                        <tr v-if="!services.data.length">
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
        <PageLinks :page="services" />
    </div>
</template>
