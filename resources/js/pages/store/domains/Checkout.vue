<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Plus, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { countryName, formatMoney } from '@/lib/format';
import { search } from '@/routes/domains';
import { show, store } from '@/routes/domains/order';
import type { Availability } from '@/types/domain';

const props = defineProps<{
    domain: string;
    action: 'register' | 'transfer';
    years: number;
    max_years: number;
    currency: string;
    renew_price: number;
    quote: {
        subtotal: number;
        tax_name: string | null;
        tax_rate: number;
        tax: number;
        total: number;
    };
    /** Null for a transfer. */
    availability: Availability | null;
    /** Ours; empty when there are none. */
    nameservers: string[];
    profile: Record<string, string | null> | null;
    countries: string[];
}>();

const page = usePage();
const isTransfer = computed(() => props.action === 'transfer');
const yearsText = (years: number) =>
    `${years} ${years === 1 ? 'year' : 'years'}`;

// A transfer to other nameservers can take a website offline, so nothing is chosen for them.
const isOwn = ref(isTransfer.value || !props.nameservers.length);
const ownCount = ref(2);

const sortedCountries = computed(() =>
    props.countries
        .map((code) => ({ code, name: countryName(code) }))
        .sort((a, b) => a.name.localeCompare(b.name)),
);

const chosenYears = ref(props.years);
const isLoading = ref(false);
// The tax depends on it.
const country = ref(props.profile?.country ?? '');

// The server does the sums. What is filled in below stays.
function reload(): void {
    router.get(
        show().url,
        {
            name: props.domain,
            action: props.action,
            years: chosenYears.value,
            currency: props.currency,
            country: country.value,
        },
        {
            only: ['years', 'currency', 'renew_price', 'quote'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (isLoading.value = true),
            onFinish: () => {
                isLoading.value = false;
                chosenYears.value = props.years;
            },
        },
    );
}

const fields = [
    { name: 'company', label: 'Company (optional)', auto: 'organization' },
    {
        name: 'phone',
        label: 'Phone, with country code',
        auto: 'tel',
        type: 'tel',
        required: true,
        placeholder: '+880 1700-000000',
    },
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
    {
        name: 'postcode',
        label: 'Postcode',
        auto: 'postal-code',
        required: true,
    },
    { name: 'tax_number', label: 'Tax number (optional)', auto: 'off' },
];
</script>

<template>
    <Head :title="`${isTransfer ? 'Transfer' : 'Order'} ${domain}`" />

    <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
        <Link
            :href="search({ query: { q: domain, currency } })"
            class="inline-flex items-center gap-1.5 rounded-md text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            ><ArrowLeft class="size-4" aria-hidden="true" /> Back to the
            search</Link
        >
        <h1 class="mt-4 text-3xl font-semibold tracking-tight break-words">
            {{ isTransfer ? 'Transfer' : 'Order' }} {{ domain }}
        </h1>
        <p
            v-if="isTransfer"
            class="mt-1.5 max-w-2xl text-pretty text-muted-foreground"
        >
            Move the domain from your current registrar to us.
        </p>

        <p
            v-if="availability === 'taken' || availability === 'unknown'"
            role="alert"
            class="mt-6 flex gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {{
                availability === 'taken'
                    ? 'This domain is already taken. Go back to the search for other names.'
                    : 'We could not find out if this domain is free. Please try again later.'
            }}
        </p>
        <p
            v-else-if="availability === 'likely'"
            class="mt-6 rounded-xl border border-sky-500/30 bg-sky-500/10 px-4 py-3 text-sm text-sky-800 dark:text-sky-300"
        >
            This domain looks free, but we can only be sure after we check it by
            hand. We do that after your order.
        </p>

        <Form
            v-bind="store.form()"
            class="mt-8 grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_23rem] lg:gap-8"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="name" :value="domain" />
            <input type="hidden" name="action" :value="action" />
            <input type="hidden" name="years" :value="years" />
            <input type="hidden" name="currency" :value="currency" />
            <input type="hidden" name="total" :value="quote.total" />
            <input
                type="hidden"
                name="own_nameservers"
                :value="isOwn ? '1' : '0'"
            />

            <div class="space-y-6">
                <section
                    v-if="isTransfer"
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <h2 class="text-lg font-medium">Transfer code</h2>
                    <p
                        id="auth_code_help"
                        class="mt-1 mb-5 text-sm text-pretty text-muted-foreground"
                    >
                        Unlock the domain at your current registrar and ask them
                        for the code. It is also called auth code or EPP code.
                    </p>
                    <div class="grid max-w-md gap-2">
                        <Label for="auth_code">Auth code</Label>
                        <Input
                            id="auth_code"
                            name="auth_code"
                            required
                            maxlength="255"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            class="font-mono"
                            aria-describedby="auth_code_help"
                        />
                        <InputError :message="errors.auth_code" />
                    </div>
                </section>

                <section
                    v-else
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <h2 class="text-lg font-medium">
                        <label for="years">For how long?</label>
                    </h2>
                    <div class="mt-4 max-w-md">
                        <select
                            id="years"
                            v-model.number="chosenYears"
                            :disabled="max_years === 1 || isLoading"
                            class="h-9 w-full rounded-2xl border border-input bg-card px-3 text-sm shadow-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                            @change="reload"
                        >
                            <option
                                v-for="item in max_years"
                                :key="item"
                                :value="item"
                            >
                                {{ yearsText(item) }}
                            </option>
                        </select>
                        <InputError class="mt-2" :message="errors.years" />
                    </div>
                </section>

                <fieldset
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        Nameservers
                    </legend>
                    <p
                        class="clear-both mb-5 text-sm text-pretty text-muted-foreground"
                    >
                        {{
                            isTransfer
                                ? 'The domain uses these after the transfer. To keep your website and email working, give the ones it uses now.'
                                : 'They tell the internet where the website and email of the domain are.'
                        }}
                    </p>
                    <div
                        v-if="nameservers.length"
                        class="mb-5 grid gap-3 sm:grid-cols-2"
                    >
                        <label
                            v-for="own in [false, true]"
                            :key="String(own)"
                            class="flex cursor-pointer items-start gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                v-model="isOwn"
                                type="radio"
                                class="mt-0.5 size-4 shrink-0 accent-primary outline-none"
                                :value="own"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    own ? 'Other nameservers' : 'Ours'
                                }}</span>
                                <span
                                    class="block text-xs break-all text-muted-foreground"
                                    >{{
                                        own
                                            ? 'You type them yourself'
                                            : nameservers.join(', ')
                                    }}</span
                                >
                            </span>
                        </label>
                    </div>
                    <div v-if="isOwn" class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-for="number in ownCount"
                            :key="number"
                            class="grid content-start gap-2"
                        >
                            <Label :for="`nameserver_${number}`"
                                >Nameserver {{ number }}</Label
                            >
                            <Input
                                :id="`nameserver_${number}`"
                                name="nameservers[]"
                                :required="number <= 2"
                                maxlength="253"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                            />
                        </div>
                        <div v-if="ownCount < 6" class="sm:col-span-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="ownCount++"
                                ><Plus aria-hidden="true" /> Add another</Button
                            >
                        </div>
                    </div>
                    <InputError class="mt-3" :message="errors.nameservers" />
                </fieldset>

                <fieldset
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        Owner and billing details
                    </legend>
                    <p
                        class="clear-both mb-5 text-sm text-pretty break-words text-muted-foreground"
                    >
                        The domain and the invoice are for
                        {{ page.props.auth.user.name }},
                        {{ page.props.auth.user.email }}. We send the name,
                        email address and the details below to the registrar, as
                        the owner of the domain, so they must be correct.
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
                                :type="field.type ?? 'text'"
                                :placeholder="field.placeholder"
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
                                v-model="country"
                                name="country"
                                required
                                autocomplete="country"
                                @change="reload"
                                class="h-9 w-full rounded-2xl border border-input bg-card px-3 text-sm shadow-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                            >
                                <option value="">Choose a country</option>
                                <option
                                    v-for="item in sortedCountries"
                                    :key="item.code"
                                    :value="item.code"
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
                <div>
                    <h2 class="text-lg font-medium">Your order</h2>
                    <p class="mt-1 font-medium break-all">{{ domain }}</p>
                </div>
                <dl
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-3 tabular-nums transition-opacity [&_dd]:pl-4 [&_dd]:text-right [&_dt]:break-words"
                    :class="{ 'opacity-50': isLoading }"
                >
                    <dt>
                        {{ isTransfer ? 'Transfer' : 'Registration' }},
                        {{ yearsText(years) }}
                    </dt>
                    <dd>{{ formatMoney(quote.subtotal, currency) }}</dd>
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
                <p class="text-muted-foreground tabular-nums">
                    Renewal: {{ formatMoney(renew_price, currency) }} a year{{
                        quote.tax_rate ? ', without tax' : ''
                    }}.
                </p>

                <p
                    class="flex gap-3 rounded-lg bg-amber-500/10 p-3 text-pretty text-amber-800 dark:text-amber-300"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span v-if="isTransfer"
                        >Check that this is your domain and that the code is
                        right.</span
                    >
                    <span v-else
                        >Check the spelling. A registration cannot be undone or
                        changed to another name.</span
                    >
                </p>

                <InputError
                    role="alert"
                    :message="errors.order ?? errors.total ?? errors.currency"
                />
                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="processing || isLoading"
                    >Place order</Button
                >
                <p class="text-center text-xs text-muted-foreground">
                    You choose how to pay on the next page.
                </p>
            </aside>
        </Form>
    </div>
</template>
