<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Globe, Plus, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useListQuery';
import { formatMoney } from '@/lib/format';
import { edit as domainSettings } from '@/routes/admin/domain-settings';
import { create, edit, index } from '@/routes/admin/tlds';

type Tld = {
    id: number;
    name: string;
    max_years: number;
    is_active: boolean;
    registrar: string;
    registrar_is_on: boolean;
    prices: {
        currency: string;
        register: number;
        renew: number;
        transfer: number | null;
    }[];
};

defineProps<{ tlds: Tld[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Domain prices', href: index() }] },
});

function look(tld: Tld): { label: string; tone: string } {
    if (!tld.is_active) {
        return { label: 'Off', tone: 'bg-muted text-muted-foreground' };
    }

    return tld.registrar_is_on
        ? {
              label: 'For sale',
              tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
          }
        : {
              label: 'Not for sale',
              tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
          };
}
</script>

<template>
    <Head title="Domain prices" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Domain prices"
                description="The endings you sell, and what one year costs"
            />
            <Button v-if="tlds.length" as-child>
                <Link :href="create()"><Plus /> Add ending</Link>
            </Button>
        </div>

        <div
            v-if="!tlds.length"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-14 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Globe class="size-6" aria-hidden="true" />
            </span>
            <h3 class="mt-4 font-medium">No endings yet</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Add one, like .com, with its prices. Customers can then search
                for a name and order it.
            </p>
            <Button as-child class="mt-6">
                <Link :href="create()"><Plus /> Add ending</Link>
            </Button>
        </div>

        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/30 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Ending</th>
                        <th class="p-3 text-right font-medium">Register</th>
                        <th class="p-3 text-right font-medium">Renew</th>
                        <th class="p-3 text-right font-medium">Transfer</th>
                        <th class="hidden p-3 font-medium md:table-cell">
                            Registrar
                        </th>
                        <th class="p-3 font-medium">Store</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="tld in tlds"
                        :key="tld.id"
                        class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                        @click="openRow($event, edit.url(tld.id))"
                    >
                        <td class="p-3">
                            <Link
                                :href="edit(tld.id)"
                                class="font-medium whitespace-nowrap underline-offset-4 hover:underline"
                                >.{{ tld.name }}</Link
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                tld.max_years === 1
                                    ? '1 year at a time'
                                    : `Up to ${tld.max_years} years`
                            }}</span>
                        </td>
                        <td
                            v-for="action in [
                                'register',
                                'renew',
                                'transfer',
                            ] as const"
                            :key="action"
                            class="p-3 text-right whitespace-nowrap tabular-nums"
                        >
                            <span
                                v-for="price in tld.prices"
                                :key="price.currency"
                                class="block"
                                >{{
                                    price[action] === null
                                        ? 'Not sold'
                                        : formatMoney(
                                              price[action],
                                              price.currency,
                                          )
                                }}</span
                            >
                            <template v-if="!tld.prices.length">–</template>
                        </td>
                        <td class="hidden p-3 md:table-cell">
                            {{ tld.registrar }}
                            <Link
                                v-if="!tld.registrar_is_on"
                                :href="domainSettings()"
                                class="mt-0.5 flex items-center gap-1 text-xs text-amber-700 underline-offset-4 hover:underline dark:text-amber-300"
                                ><TriangleAlert
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />Switched off</Link
                            >
                        </td>
                        <td class="p-3">
                            <span
                                class="inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-current/20 ring-inset"
                                :class="look(tld).tone"
                                ><span
                                    class="size-1.5 rounded-full bg-current"
                                    aria-hidden="true"
                                ></span
                                >{{ look(tld).label }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
