<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Server } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { home } from '@/routes';
import { index, show } from '@/routes/services';
import type { Paginated } from '@/types/billing';
import type { ServiceRow } from '@/types/service';

defineProps<{ services: Paginated<ServiceRow> }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Hosting', href: index() }] },
});
</script>

<template>
    <Head title="Hosting" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading title="Hosting" description="Your hosting plans" />
            <Button
                v-if="services.data.length"
                variant="outline"
                class="mb-8"
                as-child
            >
                <Link :href="home()">Order hosting</Link>
            </Button>
        </div>

        <div
            v-if="!services.data.length"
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

        <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="service in services.data"
                :key="service.id"
                class="min-w-0"
            >
                <Link
                    :href="show(service.id)"
                    class="group flex h-full flex-col rounded-2xl border bg-card p-5 text-card-foreground shadow-sm transition outline-none hover:border-primary/40 hover:shadow-md focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <Server class="size-5" aria-hidden="true" />
                        </span>
                        <ServiceStatusBadge
                            :status="service.status"
                            for-customer
                        />
                    </div>
                    <h3
                        class="mt-4 flex items-center justify-between gap-2 text-lg font-semibold tracking-tight"
                    >
                        <span class="min-w-0 break-words">{{
                            service.plan_name
                        }}</span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </h3>
                    <dl
                        class="mt-auto flex flex-wrap justify-between gap-x-6 gap-y-3 pt-5 text-sm"
                    >
                        <div>
                            <dt class="text-muted-foreground">
                                {{ cycleLabels[service.cycle] }}
                            </dt>
                            <dd class="mt-0.5 font-medium tabular-nums">
                                {{
                                    formatMoney(
                                        service.amount,
                                        service.currency,
                                    )
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="
                                service.next_due_at &&
                                service.status !== 'terminated'
                            "
                            class="text-right"
                        >
                            <dt class="text-muted-foreground">Next due date</dt>
                            <dd class="mt-0.5 font-medium tabular-nums">
                                {{ formatDate(service.next_due_at) }}
                            </dd>
                        </div>
                    </dl>
                </Link>
            </li>
        </ul>
        <PageLinks :page="services" />
    </div>
</template>
