<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Globe, Plus, TriangleAlert } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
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

    <div class="max-w-5xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="Domain prices"
                description="The endings you sell, and what one year costs"
            />
            <Button v-if="tlds.length" as-child class="mb-8">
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

        <ul
            v-else
            class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <li
                v-for="tld in tlds"
                :key="tld.id"
                class="relative grid gap-4 p-4 transition-colors focus-within:bg-muted/40 hover:bg-muted/40 sm:p-5 md:grid-cols-[minmax(0,1fr)_24rem_1rem] md:items-center md:gap-6"
            >
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <Link
                            :href="edit(tld.id)"
                            class="rounded-sm text-base font-semibold break-all outline-none after:absolute after:inset-0 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >.{{ tld.name }}</Link
                        >
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-current/20 ring-inset"
                            :class="look(tld).tone"
                        >
                            <span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span>
                            {{ look(tld).label }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ tld.registrar }} ·
                        {{
                            tld.max_years === 1
                                ? '1 year at a time'
                                : `up to ${tld.max_years} years`
                        }}
                    </p>
                    <p
                        v-if="!tld.registrar_is_on"
                        class="mt-2 flex items-start gap-1.5 text-sm text-amber-700 dark:text-amber-300"
                    >
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            This registrar is switched off.
                            <Link
                                :href="domainSettings()"
                                class="relative z-10 underline underline-offset-4"
                                >Domain settings</Link
                            >
                        </span>
                    </p>
                </div>

                <table
                    v-if="tld.prices.length"
                    class="w-full table-fixed text-right text-sm tabular-nums"
                >
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th class="w-12 pb-1">
                                <span class="sr-only">Currency</span>
                            </th>
                            <th class="pb-1 font-normal">Register</th>
                            <th class="pb-1 font-normal">Renew</th>
                            <th class="pb-1 font-normal">Transfer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="price in tld.prices" :key="price.currency">
                            <th
                                class="py-0.5 text-left text-xs font-medium text-muted-foreground"
                            >
                                {{ price.currency }}
                            </th>
                            <td class="py-0.5 font-medium">
                                {{
                                    formatMoney(price.register, price.currency)
                                }}
                            </td>
                            <td class="py-0.5">
                                {{ formatMoney(price.renew, price.currency) }}
                            </td>
                            <td class="py-0.5">
                                <template v-if="price.transfer !== null">{{
                                    formatMoney(price.transfer, price.currency)
                                }}</template>
                                <span v-else class="text-muted-foreground"
                                    >Not sold</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-muted-foreground md:text-right">
                    No prices yet
                </p>

                <ChevronRight
                    class="hidden size-4 text-muted-foreground md:block"
                    aria-hidden="true"
                />
            </li>
        </ul>
    </div>
</template>
