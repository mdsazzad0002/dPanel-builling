<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { Check, Package, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cycleLabels, formatMoney, formatStorage } from '@/lib/format';
import { home } from '@/routes';
import { show as checkout } from '@/routes/checkout';
import { search } from '@/routes/domains';
import type { PackageLimits, StorePlan } from '@/types/plan';

const props = defineProps<{
    plans: StorePlan[];
    currency: string;
    currencies: string[];
    cycles: { value: string; months: number }[];
    sells_domains: boolean;
}>();

const page = usePage();

const soldCycles = computed(() =>
    props.cycles.filter((cycle) =>
        props.plans.some((plan) => plan.prices[cycle.value]),
    ),
);
const chosen = ref<string | null>(null);
// The choice may not be sold in another currency; then the first one is.
const cycle = computed(
    () =>
        soldCycles.value.find((item) => item.value === chosen.value) ??
        soldCycles.value[0],
);
const visiblePlans = computed(() =>
    props.plans.flatMap((plan) => {
        const price = cycle.value && plan.prices[cycle.value.value];

        if (!price || !cycle.value) {
            return [];
        }

        const { months } = cycle.value;

        return [
            {
                ...plan,
                price,
                // Only when it is exact: a rounded price is not the price.
                monthly:
                    months > 1 && price.amount % months === 0
                        ? price.amount / months
                        : null,
            },
        ];
    }),
);

const count = (amount: number, one: string, many: string) =>
    `${amount} ${amount === 1 ? one : many}`;

function limitLines(limits: PackageLimits): string[] {
    return [
        `${formatStorage(limits.storage_mb)} storage`,
        limits.bandwidth_gb
            ? `${limits.bandwidth_gb} GB bandwidth a month`
            : 'Unlimited bandwidth',
        limits.websites ? count(limits.websites, 'website', 'websites') : '',
        limits.databases
            ? count(limits.databases, 'database', 'databases')
            : '',
        limits.mailboxes ? count(limits.mailboxes, 'mailbox', 'mailboxes') : '',
    ].filter(Boolean);
}
</script>

<template>
    <Head title="Hosting plans" />

    <section class="relative isolate overflow-hidden border-b">
        <div class="bg-glow absolute inset-0 -z-10" aria-hidden="true" />
        <div class="bg-grid absolute inset-0 -z-10" aria-hidden="true" />
        <div
            class="mx-auto w-full max-w-6xl px-4 py-16 text-center sm:px-6 sm:py-24"
        >
            <p
                class="inline-flex max-w-full items-center gap-2 rounded-full border bg-card/70 px-3 py-1 text-sm font-medium break-words text-muted-foreground shadow-sm backdrop-blur"
            >
                <span
                    class="size-1.5 shrink-0 rounded-full bg-primary"
                    aria-hidden="true"
                />
                {{ page.props.name }}
            </p>
            <h1
                class="text-gradient mx-auto mt-5 max-w-3xl pb-1 text-4xl font-extrabold tracking-tight text-balance break-words sm:text-5xl lg:text-6xl"
            >
                {{ page.props.tagline || 'Hosting plans' }}
            </h1>
            <p
                v-if="plans.length"
                class="mx-auto mt-5 max-w-xl text-lg text-pretty text-muted-foreground"
            >
                Choose a plan and how often you want to pay, then order online.
            </p>
            <div v-if="sells_domains" class="mx-auto mt-8 max-w-xl">
                <Form
                    v-bind="search.form()"
                    role="search"
                    class="flex gap-2 rounded-2xl border bg-card p-2 shadow-lg ring-4 ring-primary/5"
                    v-slot="{ processing }"
                >
                    <Input
                        name="q"
                        type="search"
                        required
                        maxlength="255"
                        placeholder="example.com"
                        aria-label="Domain name"
                        autocapitalize="none"
                        autocomplete="off"
                        spellcheck="false"
                        class="h-10 border-0 bg-transparent text-base shadow-none md:text-base dark:bg-transparent"
                    />
                    <Button type="submit" size="lg" :disabled="processing">
                        <Search aria-hidden="true" />
                        Search
                    </Button>
                </Form>
                <Link
                    :href="search()"
                    class="mt-3 inline-block rounded-md text-sm text-muted-foreground underline underline-offset-4 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >See all domain prices</Link
                >
            </div>
        </div>
    </section>

    <div class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 sm:py-14">
        <div
            v-if="!plans.length"
            class="mx-auto flex max-w-md flex-col items-center rounded-2xl border bg-card px-6 py-12 text-center shadow-sm"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10"
            >
                <Package class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 text-muted-foreground">
                No plans are for sale right now. Please come back later.
            </p>
        </div>

        <template v-else>
            <div
                v-if="soldCycles.length > 1 || currencies.length > 1"
                class="mb-10 flex flex-wrap items-center justify-center gap-3"
            >
                <div
                    v-if="soldCycles.length > 1"
                    class="flex flex-wrap justify-center gap-1 rounded-xl border bg-muted/50 p-1"
                    role="group"
                    aria-label="Billing cycle"
                >
                    <Button
                        v-for="item in soldCycles"
                        :key="item.value"
                        size="sm"
                        :variant="
                            item.value === cycle?.value ? 'default' : 'ghost'
                        "
                        :aria-pressed="item.value === cycle?.value"
                        @click="chosen = item.value"
                        >{{ cycleLabels[item.value] }}</Button
                    >
                </div>
                <div
                    v-if="currencies.length > 1"
                    class="flex gap-1 rounded-xl border bg-muted/50 p-1"
                    role="group"
                    aria-label="Currency"
                >
                    <Button
                        v-for="item in currencies"
                        :key="item"
                        size="sm"
                        :variant="item === currency ? 'default' : 'ghost'"
                        as-child
                    >
                        <Link
                            :href="home({ query: { currency: item } })"
                            :aria-current="
                                item === currency ? 'true' : undefined
                            "
                            preserve-scroll
                            preserve-state
                            >{{ item }}</Link
                        >
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap justify-center gap-6">
                <article
                    v-for="plan in visiblePlans"
                    :key="plan.id"
                    class="group relative flex w-full max-w-md flex-col overflow-hidden rounded-3xl border bg-card p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg sm:w-[calc(50%-0.75rem)] sm:p-8 lg:w-[calc((100%-3rem)/3)]"
                >
                    <div
                        class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-primary/70 to-transparent opacity-0 transition group-hover:opacity-100"
                        aria-hidden="true"
                    />
                    <h2 class="text-xl font-bold break-words">
                        {{ plan.name }}
                    </h2>
                    <div class="mt-4 tabular-nums">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span
                                class="text-5xl font-extrabold tracking-tight"
                                >{{
                                    formatMoney(plan.price.amount, currency)
                                }}</span
                            >
                            <span class="text-sm text-muted-foreground"
                                >/
                                {{
                                    cycle.months === 1
                                        ? 'month'
                                        : `${cycle.months} months`
                                }}</span
                            >
                        </p>
                        <p
                            v-if="plan.monthly"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            That is
                            <span class="font-medium text-foreground">{{
                                formatMoney(plan.monthly, currency)
                            }}</span>
                            a month
                        </p>
                        <p
                            v-if="plan.price.setup_fee"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            plus
                            {{ formatMoney(plan.price.setup_fee, currency) }}
                            setup, once
                        </p>
                    </div>

                    <p
                        v-if="plan.description"
                        class="mt-4 text-sm break-words text-muted-foreground"
                    >
                        {{ plan.description }}
                    </p>

                    <ul class="mt-6 mb-8 space-y-3 border-t pt-6 text-sm">
                        <li
                            v-for="line in [
                                ...limitLines(plan.limits),
                                ...plan.features,
                            ]"
                            :key="line"
                            class="flex gap-3"
                        >
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                            >
                                <Check
                                    class="size-3"
                                    stroke-width="3"
                                    aria-hidden="true"
                                />
                            </span>
                            <span class="min-w-0 break-words">{{ line }}</span>
                        </li>
                    </ul>

                    <Button size="lg" class="mt-auto w-full" as-child>
                        <Link
                            :href="
                                checkout(plan.id, {
                                    query: { currency, cycle: cycle.value },
                                })
                            "
                            :aria-label="`Order ${plan.name}`"
                            >Order</Link
                        >
                    </Button>
                </article>
            </div>
        </template>
    </div>
</template>
