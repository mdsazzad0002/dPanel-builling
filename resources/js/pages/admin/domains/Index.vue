<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Globe, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/admin/domains';
import type { Paginated } from '@/types/billing';
import type { DomainRow } from '@/types/domain';

defineProps<{
    domains: Paginated<
        DomainRow & {
            customer: { name: string; email: string };
            registrar: string;
            needs_attention: boolean;
        }
    >;
    filter: string;
    filters: string[];
    search: string;
    attention_count: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All domains', href: index() }] },
});

const labels: Record<string, string> = {
    '': 'All',
    attention: 'Needs attention',
    pending: 'Being registered',
    transferring: 'Being transferred',
    active: 'Active',
    expired: 'Expired',
    closed: 'Closed',
};
</script>

<template>
    <Head title="All domains" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All domains"
            description="Every domain that customers have with us"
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
                    placeholder="Domain, name or email"
                    aria-label="Search domains"
                />
                <Button type="submit" variant="outline">Search</Button>
            </Form>
        </div>

        <div
            v-if="!domains.data.length"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center"
        >
            <span
                class="mb-4 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <Globe class="size-5" aria-hidden="true" />
            </span>
            <template v-if="filter || search">
                <p class="font-medium">No domains found</p>
                <Button variant="outline" size="sm" class="mt-4" as-child>
                    <Link :href="index()">Show all domains</Link>
                </Button>
            </template>
            <template v-else>
                <p class="font-medium">No domains yet</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    A domain comes here when a customer pays for it.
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
                        <th class="px-4 py-3 font-medium">Domain</th>
                        <th class="hidden px-4 py-3 font-medium md:table-cell">
                            Customer
                        </th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="hidden px-4 py-3 font-medium lg:table-cell">
                            Registrar
                        </th>
                        <th class="hidden px-4 py-3 font-medium lg:table-cell">
                            Ends
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="domain in domains.data"
                        :key="domain.id"
                        class="border-b align-top transition-colors last:border-0 hover:bg-muted/40"
                    >
                        <td class="px-4 py-3">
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
                        <td
                            class="hidden px-4 py-3 wrap-anywhere md:table-cell"
                        >
                            {{ domain.customer.name }}
                            <div class="text-xs text-muted-foreground">
                                {{ domain.customer.email }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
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
                        <td
                            class="hidden px-4 py-3 wrap-anywhere lg:table-cell"
                        >
                            {{ domain.registrar }}
                        </td>
                        <td class="hidden px-4 py-3 lg:table-cell">
                            {{ formatDate(domain.expires_at) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <PageLinks :page="domains" />
    </div>
</template>
