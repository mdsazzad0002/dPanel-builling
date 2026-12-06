<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Cpu, Disc3, HardDrive, MemoryStick } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    countryName,
    cycleLabels,
    formatMoney,
    formatStorage,
} from '@/lib/format';
import { home } from '@/routes';
import { show, store } from '@/routes/checkout';
import type { PackageLimits } from '@/types/plan';

const props = defineProps<{
    plan: {
        id: number;
        name: string;
        description: string | null;
        limits: PackageLimits | null;
    };
    /** Only for a VPS: the systems to choose from. */
    operating_systems: { key: string; name: string }[] | null;
    prices: { cycle: string; amount: number; setup_fee: number }[];
    currency: string;
    cycle: string;
    coupon: string | null;
    coupon_error: string | null;
    quote: {
        discount: number;
        tax_name: string | null;
        tax_rate: number;
        tax: number;
        total: number;
    };
    profile: Record<string, string | null> | null;
    countries: string[];
}>();

const page = usePage();
const couponInput = ref(props.coupon ?? '');
// Kept when the cycle or coupon reloads the page.
const os = ref(props.operating_systems?.[0]?.key ?? '');
const specs = computed(() => {
    const limits = props.plan.limits;

    return limits?.cpu_cores
        ? [
              { icon: Cpu, label: `${limits.cpu_cores} vCPU` },
              {
                  icon: MemoryStick,
                  label: `${formatStorage(limits.memory_mb ?? 0)} RAM`,
              },
              {
                  icon: HardDrive,
                  label: `${formatStorage(limits.storage_mb)} disk`,
              },
          ]
        : [];
});
const price = computed(
    () =>
        props.prices.find((item) => item.cycle === props.cycle) ??
        props.prices[0],
);
const sortedCountries = computed(() =>
    props.countries
        .map((code) => ({ code, name: countryName(code) }))
        .sort((a, b) => a.name.localeCompare(b.name)),
);

// The server does the sums. What is filled in below stays.
function reload(changes: { cycle?: string; coupon?: string }): void {
    router.get(
        show(props.plan.id).url,
        {
            currency: props.currency,
            cycle: changes.cycle ?? props.cycle,
            coupon: changes.coupon ?? props.coupon ?? '',
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const fields = [
    { name: 'company', label: 'Company (optional)', auto: 'organization' },
    { name: 'phone', label: 'Phone', auto: 'tel', required: true },
    {
        name: 'address',
        label: 'Address',
        auto: 'street-address',
        required: true,
    },
    { name: 'city', label: 'City', auto: 'address-level2', required: true },
    {
        name: 'state',
        label: 'State or region (optional)',
        auto: 'address-level1',
    },
    { name: 'postcode', label: 'Postcode (optional)', auto: 'postal-code' },
    { name: 'tax_number', label: 'Tax number (optional)', auto: 'off' },
];
</script>

<template>
    <Head :title="`Order ${plan.name}`" />

    <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
        <Link
            :href="home({ query: { currency } })"
            class="inline-flex items-center gap-1.5 rounded-md text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            ><ArrowLeft class="size-4" aria-hidden="true" /> All plans</Link
        >
        <h1 class="mt-4 text-3xl font-semibold tracking-tight break-words">
            Order {{ plan.name }}
        </h1>
        <p
            v-if="plan.description"
            class="mt-1.5 max-w-2xl break-words text-muted-foreground"
        >
            {{ plan.description }}
        </p>

        <Form
            v-bind="store.form(plan.id)"
            class="mt-8 grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_23rem] lg:gap-8"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="currency" :value="currency" />
            <input type="hidden" name="cycle" :value="cycle" />
            <input type="hidden" name="coupon" :value="coupon ?? ''" />
            <input type="hidden" name="total" :value="quote.total" />

            <div class="space-y-6">
                <fieldset
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-4 w-full text-lg font-medium">
                        How often do you pay?
                    </legend>
                    <div class="clear-both grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="item in prices"
                            :key="item.cycle"
                            class="flex cursor-pointer items-center gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                type="radio"
                                class="size-4 shrink-0 accent-primary outline-none"
                                :checked="item.cycle === cycle"
                                :value="item.cycle"
                                @change="reload({ cycle: item.cycle })"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    cycleLabels[item.cycle]
                                }}</span>
                                <span
                                    v-if="item.setup_fee"
                                    class="block text-xs text-muted-foreground tabular-nums"
                                    >plus
                                    {{ formatMoney(item.setup_fee, currency) }}
                                    setup, once</span
                                >
                            </span>
                            <span class="font-semibold tabular-nums">{{
                                formatMoney(item.amount, currency)
                            }}</span>
                        </label>
                    </div>
                </fieldset>

                <fieldset
                    v-if="operating_systems"
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        Your server
                    </legend>
                    <ul
                        v-if="specs.length"
                        class="clear-both mb-5 flex flex-wrap gap-2 text-sm"
                    >
                        <li
                            v-for="spec in specs"
                            :key="spec.label"
                            class="flex items-center gap-1.5 rounded-lg bg-muted px-2.5 py-1 font-medium"
                        >
                            <component
                                :is="spec.icon"
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />
                            {{ spec.label }}
                        </li>
                    </ul>
                    <p class="clear-both mb-3 text-sm font-medium">
                        Operating system
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="item in operating_systems"
                            :key="item.key"
                            class="flex cursor-pointer items-center gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-4 has-focus-visible:ring-ring/20"
                        >
                            <input
                                v-model="os"
                                type="radio"
                                name="os"
                                :value="item.key"
                                class="size-4 shrink-0 accent-primary"
                            />
                            <Disc3
                                class="size-5 text-primary"
                                aria-hidden="true"
                            />
                            <span class="font-medium">{{ item.name }}</span>
                        </label>
                    </div>
                    <InputError class="mt-2" :message="errors.os" />

                    <div class="mt-5 grid gap-2 sm:max-w-sm">
                        <Label for="hostname">Server name (optional)</Label>
                        <Input
                            id="hostname"
                            name="hostname"
                            maxlength="63"
                            placeholder="my-server"
                            autocapitalize="none"
                            spellcheck="false"
                        />
                        <p class="text-xs text-muted-foreground">
                            Letters, digits and dashes. You get the root
                            password in your account once the server is ready.
                        </p>
                        <InputError :message="errors.hostname" />
                    </div>
                </fieldset>

                <fieldset
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        Billing details
                    </legend>
                    <p
                        class="clear-both mb-5 text-sm break-words text-muted-foreground"
                    >
                        The invoice is for {{ page.props.auth.user.name }},
                        {{ page.props.auth.user.email }}.
                    </p>
                    <div class="grid gap-x-4 gap-y-5 sm:grid-cols-2">
                        <div
                            v-for="field in fields"
                            :key="field.name"
                            class="grid content-start gap-2"
                        >
                            <Label :for="field.name">{{ field.label }}</Label>
                            <Input
                                :id="field.name"
                                :name="field.name"
                                :default-value="
                                    profile?.[field.name] ?? undefined
                                "
                                :autocomplete="field.auto"
                                :required="field.required"
                            />
                            <InputError :message="errors[field.name]" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="country">Country</Label>
                            <select
                                id="country"
                                name="country"
                                required
                                autocomplete="country"
                                class="h-9 w-full rounded-2xl border border-input bg-card px-3 text-sm shadow-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                            >
                                <option value="">Choose a country</option>
                                <option
                                    v-for="item in sortedCountries"
                                    :key="item.code"
                                    :value="item.code"
                                    :selected="item.code === profile?.country"
                                >
                                    {{ item.name }}
                                </option>
                            </select>
                            <InputError :message="errors.country" />
                        </div>
                    </div>
                </fieldset>
            </div>

            <aside
                class="space-y-5 rounded-2xl border bg-card p-5 text-sm shadow-sm sm:p-6 lg:sticky lg:top-6"
            >
                <h2 class="text-lg font-medium">Your order</h2>
                <dl
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-3 tabular-nums [&_dd]:pl-4 [&_dd]:text-right [&_dt]:break-words"
                >
                    <dt>{{ plan.name }}, {{ cycleLabels[cycle] }}</dt>
                    <dd>{{ formatMoney(price.amount, currency) }}</dd>
                    <template v-if="price.setup_fee">
                        <dt>Setup, once</dt>
                        <dd>{{ formatMoney(price.setup_fee, currency) }}</dd>
                    </template>
                    <template v-if="quote.discount">
                        <dt>Coupon {{ coupon }}</dt>
                        <dd>-{{ formatMoney(quote.discount, currency) }}</dd>
                    </template>
                    <template v-if="quote.tax_rate">
                        <dt>
                            {{ quote.tax_name }} ({{ quote.tax_rate / 100 }}%)
                        </dt>
                        <dd>{{ formatMoney(quote.tax, currency) }}</dd>
                    </template>
                    <dt class="border-t pt-4 text-base font-semibold">Total</dt>
                    <dd class="border-t pt-3 text-xl font-semibold">
                        {{ formatMoney(quote.total, currency) }}
                    </dd>
                </dl>

                <div class="grid gap-2">
                    <Label for="coupon_input">Coupon</Label>
                    <div class="flex gap-2">
                        <Input
                            id="coupon_input"
                            v-model="couponInput"
                            maxlength="40"
                            @keydown.enter.prevent="
                                reload({ coupon: couponInput })
                            "
                        />
                        <Button
                            type="button"
                            variant="outline"
                            @click="reload({ coupon: couponInput })"
                            >Apply</Button
                        >
                    </div>
                    <InputError :message="coupon_error ?? undefined" />
                </div>

                <InputError :message="errors.order" />
                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="processing"
                    >Place order</Button
                >
                <p class="text-center text-xs text-muted-foreground">
                    You choose how to pay on the next page.
                </p>
            </aside>
        </Form>
    </div>
</template>
