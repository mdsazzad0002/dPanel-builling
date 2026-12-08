<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useListQuery';
import { cycleLabels, formatMoney } from '@/lib/format';
import { create, edit, index } from '@/routes/admin/plans';

type Plan = {
    id: number;
    name: string;
    /** Null when its limits are set here. */
    package: string | null;
    is_public: boolean;
    is_featured: boolean;
    category: string;
    available: boolean;
    servers: string[];
    prices: { currency: string; cycle: string; amount: number }[];
};

/** In the order of the store's categories. */
const props = defineProps<{ plans: Plan[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Plans', href: index() }] },
});
const filter = ref('');
const search = ref('');

const categories = computed(() => [
    ...new Set(props.plans.map((plan) => plan.category)),
]);
const filters = computed(() => [
    { value: '', label: 'All' },
    ...categories.value.map((name) => ({ value: name, label: name })),
]);
const counts = computed(() =>
    Object.fromEntries(
        filters.value.map(({ value }) => [
            value,
            props.plans.filter((plan) => !value || plan.category === value)
                .length,
        ]),
    ),
);
const groups = computed(() => {
    const text = search.value.trim().toLowerCase();

    return categories.value
        .filter((name) => !filter.value || name === filter.value)
        .map((name): [string, Plan[]] => [
            name,
            props.plans.filter(
                (plan) =>
                    plan.category === name &&
                    `${plan.name} ${plan.package ?? ''}`
                        .toLowerCase()
                        .includes(text),
            ),
        ])
        .filter(([, items]) => items.length);
});

// Only the cycles that something is sold in.
const cycles = computed(() =>
    Object.keys(cycleLabels).filter((cycle) =>
        props.plans.some((plan) =>
            plan.prices.some((item) => item.cycle === cycle),
        ),
    ),
);

function price(plan: Plan, cycle: string): string {
    const found = plan.prices.find((item) => item.cycle === cycle);

    return found ? formatMoney(found.amount, found.currency) : '–';
}
</script>

<template>
    <Head title="Plans" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Plans"
                description="What customers can buy, and for how much"
            />
            <Button as-child
                ><Link :href="create()"><Plus /> Add plan</Link></Button
            >
        </div>
        <p
            v-if="!plans.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No plans yet.
        </p>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="filter"
                :search="search"
                placeholder="Search plans"
                :is-loading="false"
                @filter="filter = $event"
                @search="search = $event"
            />
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Plan</th>
                            <th
                                v-for="cycle in cycles"
                                :key="cycle"
                                class="p-3 text-right font-medium"
                            >
                                {{ cycleLabels[cycle] }}
                            </th>
                            <th class="p-3 font-medium">Servers</th>
                            <th class="p-3 font-medium">Store</th>
                        </tr>
                    </thead>
                    <tbody
                        v-for="[category, items] in groups"
                        :key="category"
                        class="border-b last:border-0"
                    >
                        <tr v-if="!filter">
                            <th
                                :colspan="cycles.length + 3"
                                scope="rowgroup"
                                class="border-b bg-muted/40 px-3 py-2 text-xs font-semibold text-muted-foreground"
                            >
                                {{ category }}
                            </th>
                        </tr>
                        <tr
                            v-for="plan in items"
                            :key="plan.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, edit.url(plan.id))"
                        >
                            <td class="p-3">
                                <span class="flex flex-wrap items-center gap-2"
                                    ><Link
                                        :href="edit(plan.id)"
                                        class="font-medium underline-offset-4 hover:underline"
                                        >{{ plan.name }}</Link
                                    >
                                    <span
                                        v-if="plan.is_featured"
                                        class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300"
                                        ><Star
                                            class="size-3.5 fill-current"
                                            aria-hidden="true"
                                        />Most popular</span
                                    ></span
                                >
                                <span class="text-xs text-muted-foreground">{{
                                    plan.package
                                        ? `Package ${plan.package}`
                                        : 'Own limits'
                                }}</span>
                            </td>
                            <td
                                v-for="cycle in cycles"
                                :key="cycle"
                                class="p-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ price(plan, cycle) }}
                            </td>
                            <td class="p-3">
                                {{ plan.servers.join(', ') || '–' }}
                            </td>
                            <td class="p-3">
                                <StatusPill v-if="!plan.is_public" tone="gray"
                                    >Hidden</StatusPill
                                >
                                <StatusPill
                                    v-else-if="plan.available"
                                    tone="green"
                                    >For sale</StatusPill
                                >
                                <template v-else
                                    ><StatusPill tone="red"
                                        >Not available</StatusPill
                                    >
                                    <p
                                        class="mt-1 max-w-48 text-xs text-muted-foreground"
                                    >
                                        No active server has this package, so
                                        the store does not show it.
                                    </p></template
                                >
                            </td>
                        </tr>
                    </tbody>
                    <tbody v-if="!groups.length">
                        <tr>
                            <td
                                :colspan="cycles.length + 3"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
