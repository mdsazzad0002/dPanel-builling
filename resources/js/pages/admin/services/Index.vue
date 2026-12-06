<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Server, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/admin/services';
import type { Paginated } from '@/types/billing';
import type { ServiceRow } from '@/types/service';

defineProps<{
    services: Paginated<
        ServiceRow & {
            customer: { name: string; email: string };
            server: string | null;
            needs_attention: boolean;
        }
    >;
    filter: string;
    filters: string[];
    search: string;
    attention_count: number;
    terminate_count: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All hosting', href: index() }] },
});

const labels: Record<string, string> = {
    '': 'All',
    attention: 'Needs attention',
    terminate: 'To terminate',
    pending: 'Being set up',
    failed: 'Failed',
    active: 'Active',
    suspended: 'Suspended',
    terminated: 'Closed',
};
</script>

<template>
    <Head title="All hosting" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All hosting"
            description="Every customer's hosting account"
        />

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1" role="group" aria-label="Filter">
                <Button
                    v-for="item in ['', ...filters]"
                    :key="item"
                    size="sm"
                    :variant="item === filter ? 'default' : 'ghost'"
                    as-child
                >
                    <Link
                        :href="
                            index({
                                query: {
                                    filter: item || undefined,
                                    search: search || undefined,
                                },
                            })
                        "
                        :aria-current="item === filter ? 'page' : undefined"
                        >{{ labels[item]
                        }}<span
                            v-if="item === 'attention' && attention_count"
                            class="tabular-nums"
                            >({{ attention_count }})</span
                        ><span
                            v-if="item === 'terminate' && terminate_count"
                            class="tabular-nums"
                            >({{ terminate_count }})</span
                        ></Link
                    >
                </Button>
            </div>
            <Form v-bind="index.form()" class="flex w-full gap-2 sm:w-auto">
                <input
                    v-if="filter"
                    type="hidden"
                    name="filter"
                    :value="filter"
                />
                <Input
                    name="search"
                    type="search"
                    class="sm:w-60"
                    :default-value="search"
                    placeholder="Name, email or plan"
                    aria-label="Search services"
                />
                <Button type="submit" variant="outline">Search</Button>
            </Form>
        </div>

        <div
            v-if="!services.data.length"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center"
        >
            <span
                class="mb-4 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <Server class="size-5" aria-hidden="true" />
            </span>
            <template v-if="filter || search">
                <p class="font-medium">No services found</p>
                <Button variant="outline" size="sm" class="mt-4" as-child>
                    <Link :href="index()">Show all services</Link>
                </Button>
            </template>
            <template v-else>
                <p class="font-medium">No services yet</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    A service is made here when a customer pays for a plan.
                </p>
            </template>
        </div>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/50 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Service</th>
                        <th class="hidden px-4 py-3 font-medium md:table-cell">
                            Customer
                        </th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="hidden px-4 py-3 font-medium lg:table-cell">
                            Server
                        </th>
                        <th class="hidden px-4 py-3 font-medium lg:table-cell">
                            Next due
                        </th>
                        <th
                            class="hidden px-4 py-3 text-right font-medium sm:table-cell"
                        >
                            Price
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="service in services.data"
                        :key="service.id"
                        class="border-b align-top transition-colors last:border-0 hover:bg-muted/40"
                    >
                        <td class="px-4 py-3">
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
                        <td
                            class="hidden px-4 py-3 wrap-anywhere md:table-cell"
                        >
                            {{ service.customer.name }}
                            <div class="text-xs text-muted-foreground">
                                {{ service.customer.email }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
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
                        <td
                            class="hidden px-4 py-3 wrap-anywhere lg:table-cell"
                        >
                            {{ service.server ?? 'Removed' }}
                        </td>
                        <td class="hidden px-4 py-3 lg:table-cell">
                            {{ formatDate(service.next_due_at) }}
                        </td>
                        <td
                            class="hidden px-4 py-3 text-right tabular-nums sm:table-cell"
                        >
                            {{ formatMoney(service.amount, service.currency) }}
                            <div class="text-xs text-muted-foreground">
                                {{ cycleLabels[service.cycle] }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <PageLinks :page="services" />
    </div>
</template>
