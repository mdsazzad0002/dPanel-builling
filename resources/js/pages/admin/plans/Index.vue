<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useListQuery';
import { cycleLabels, formatMoney } from '@/lib/format';
import { create, edit, index } from '@/routes/admin/plans';

defineProps<{
    plans: {
        id: number;
        name: string;
        package_slug: string;
        is_public: boolean;
        is_featured: boolean;
        category: string;
        available: boolean;
        servers: string[];
        prices: { currency: string; cycle: string; amount: number }[];
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Plans', href: index() }] },
});
</script>

<template>
    <Head title="Plans" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Plans"
                description="What customers can buy, and for how much"
            />
            <Button as-child>
                <Link :href="create()"><Plus /> Add plan</Link>
            </Button>
        </div>

        <p
            v-if="!plans.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No plans yet.
        </p>

        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/30 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Plan</th>
                        <th class="p-3 font-medium">Store</th>
                        <th class="p-3 font-medium">Prices</th>
                        <th class="p-3 font-medium">Servers</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="plan in plans"
                        :key="plan.id"
                        class="cursor-pointer border-b align-top transition-colors last:border-0 hover:bg-muted/50"
                        @click="openRow($event, edit.url(plan.id))"
                    >
                        <td class="p-3">
                            <Link
                                :href="edit(plan.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ plan.name }}</Link
                            >
                            <div class="text-xs text-muted-foreground">
                                {{ plan.category }} · Package:
                                {{ plan.package_slug }}
                            </div>
                            <Badge v-if="plan.is_featured" class="mt-1"
                                >Most popular</Badge
                            >
                        </td>
                        <td class="p-3">
                            <Badge v-if="!plan.is_public" variant="outline"
                                >Hidden</Badge
                            >
                            <Badge v-else-if="plan.available">For sale</Badge>
                            <template v-else>
                                <Badge variant="destructive"
                                    >Not available</Badge
                                >
                                <p
                                    class="mt-1 max-w-48 text-xs text-muted-foreground"
                                >
                                    No active server has this package, so the
                                    store does not show it.
                                </p>
                            </template>
                        </td>
                        <td class="p-3">
                            <div
                                v-for="price in plan.prices"
                                :key="price.currency + price.cycle"
                                class="whitespace-nowrap"
                            >
                                {{ formatMoney(price.amount, price.currency) }}
                                <span class="text-muted-foreground">{{
                                    cycleLabels[price.cycle]
                                }}</span>
                            </div>
                        </td>
                        <td class="p-3">
                            {{ plan.servers.join(', ') || '–' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
