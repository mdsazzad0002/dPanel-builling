<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Globe, Search, TriangleAlert } from '@lucide/vue';
import AutoRenewSwitch from '@/components/AutoRenewSwitch.vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { index, search, show } from '@/routes/domains';
import type { Paginated } from '@/types/billing';
import type { DomainRow } from '@/types/domain';

const props = defineProps<{
    /** `days_left` is only there when the domain ends soon. */
    domains: Paginated<
        DomainRow & { days_left: number | null; can_renew: boolean }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Domains', href: index() }] },
});
const page = usePage();
const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const daysText = (days: number) =>
    days === 0
        ? 'Ends today'
        : `Ends in ${days} ${days === 1 ? 'day' : 'days'}`;

const filters = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'pending', label: 'In progress' },
    { value: 'expired', label: 'Expired' },
    { value: 'closed', label: 'Closed' },
];
</script>

<template>
    <Head title="Domains" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading title="Domains" description="Your domain names" />
            <Button v-if="counts['']" class="mb-8" as-child>
                <Link :href="search()"
                    ><Search aria-hidden="true" /> Find a domain</Link
                >
            </Button>
        </div>

        <p
            v-if="page.props.errors.domain"
            role="alert"
            class="mb-4 rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm"
        >
            {{ page.props.errors.domain }}
        </p>

        <div
            v-if="!counts['']"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-16 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Globe class="size-6" aria-hidden="true" />
            </span>
            <h3 class="mt-4 font-medium">No domains yet</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Search for a name for your website. It appears here once it is
                paid.
            </p>
            <Button class="mt-6" as-child>
                <Link :href="search()">
                    <Search aria-hidden="true" />
                    Find a domain
                </Link>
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
                placeholder="Search your domains"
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
                            <SortHeader
                                column="expires_at"
                                :list="list"
                                @sort="sortBy"
                                >End date</SortHeader
                            >
                            <th class="p-3 font-medium">Automatic renewal</th>
                            <th class="p-3 font-medium">Status</th>
                            <th class="p-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="domain in domains.data"
                            :key="domain.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(domain.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(domain.id)"
                                    class="flex items-center gap-3 font-medium underline-offset-4 hover:underline"
                                    ><span
                                        class="hidden size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary sm:flex"
                                        ><Globe
                                            class="size-4.5"
                                            aria-hidden="true" /></span
                                    >{{ domain.name }}</Link
                                >
                            </td>
                            <td class="p-3 whitespace-nowrap tabular-nums">
                                {{ formatDate(domain.expires_at)
                                }}<span
                                    v-if="domain.days_left !== null"
                                    class="flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300"
                                    ><TriangleAlert
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ daysText(domain.days_left) }}</span
                                >
                            </td>
                            <td class="p-3">
                                <AutoRenewSwitch
                                    v-if="domain.can_renew"
                                    :domain="domain"
                                /><template v-else>–</template>
                            </td>
                            <td class="p-3">
                                <DomainStatusBadge :status="domain.status" />
                            </td>
                            <td class="p-3 text-right">
                                <Button size="sm" variant="outline" as-child
                                    ><Link
                                        :href="show(domain.id)"
                                        :aria-label="`${domain.can_renew ? 'Renew or manage' : 'See'} ${domain.name}`"
                                        >{{
                                            domain.can_renew
                                                ? 'Manage'
                                                : 'Details'
                                        }}</Link
                                    ></Button
                                >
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
