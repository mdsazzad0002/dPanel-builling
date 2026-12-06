<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Globe, Search, TriangleAlert } from '@lucide/vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { index, search, show } from '@/routes/domains';
import type { Paginated } from '@/types/billing';
import type { DomainRow } from '@/types/domain';

defineProps<{
    /** `days_left` is only there when the domain ends soon. */
    domains: Paginated<DomainRow & { days_left: number | null }>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Domains', href: index() }] },
});

const daysText = (days: number) =>
    days === 0
        ? 'Ends today'
        : `Ends in ${days} ${days === 1 ? 'day' : 'days'}`;
</script>

<template>
    <Head title="Domains" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading title="Domains" description="Your domain names" />
            <Button
                v-if="domains.data.length"
                variant="outline"
                class="mb-8"
                as-child
            >
                <Link :href="search()">
                    <Search aria-hidden="true" />
                    Find a domain
                </Link>
            </Button>
        </div>

        <div
            v-if="!domains.data.length"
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

        <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <li v-for="domain in domains.data" :key="domain.id" class="min-w-0">
                <Link
                    :href="show(domain.id)"
                    class="group flex h-full flex-col rounded-2xl border bg-card p-5 text-card-foreground shadow-sm transition outline-none hover:border-primary/40 hover:shadow-md focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <Globe class="size-5" aria-hidden="true" />
                        </span>
                        <DomainStatusBadge :status="domain.status" />
                    </div>
                    <h3
                        class="mt-4 flex items-center justify-between gap-2 text-lg font-semibold tracking-tight"
                    >
                        <span class="min-w-0 break-words">{{
                            domain.name
                        }}</span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </h3>
                    <p
                        v-if="domain.days_left !== null"
                        class="mt-2 flex items-center gap-1.5 text-sm font-medium text-amber-700 dark:text-amber-300"
                    >
                        <TriangleAlert
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{ daysText(domain.days_left) }}
                    </p>
                    <dl
                        v-if="domain.status !== 'closed'"
                        class="mt-auto flex flex-wrap justify-between gap-x-6 gap-y-3 pt-5 text-sm"
                    >
                        <div>
                            <dt class="text-muted-foreground">
                                {{
                                    domain.status === 'expired'
                                        ? 'Ended on'
                                        : 'End date'
                                }}
                            </dt>
                            <dd class="mt-0.5 font-medium tabular-nums">
                                {{
                                    domain.expires_at
                                        ? formatDate(domain.expires_at)
                                        : 'Not known yet'
                                }}
                            </dd>
                        </div>
                        <div class="text-right">
                            <dt class="text-muted-foreground">
                                Automatic renewal
                            </dt>
                            <dd class="mt-0.5 font-medium">
                                {{ domain.auto_renew ? 'On' : 'Off' }}
                            </dd>
                        </div>
                    </dl>
                </Link>
            </li>
        </ul>
        <PageLinks :page="domains" />
    </div>
</template>
