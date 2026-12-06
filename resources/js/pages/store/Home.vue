<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    ChevronDown,
    CreditCard,
    Globe,
    LayoutDashboard,
    MailCheck,
    Package,
    Rocket,
    Search,
    ShieldCheck,
    ShoppingCart,
    Sparkles,
    TrendingUp,
    Wallet,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { categoryIcons } from '@/lib/categories';
import { cycleLabels, formatMoney, formatStorage } from '@/lib/format';
import { dashboard, home, register } from '@/routes';
import { show as checkout } from '@/routes/checkout';
import { search } from '@/routes/domains';
import type { PackageLimits, PlanCategoryInfo, StorePlan } from '@/types/plan';

const props = defineProps<{
    plans: StorePlan[];
    currency: string;
    currencies: string[];
    cycles: { value: string; months: number }[];
    categories: PlanCategoryInfo[];
    /** From the menu: ?category=vps */
    category: string | null;
    sells_domains: boolean;
    endings: { tld: string; register: number }[];
    payment_methods: string[];
}>();

const page = usePage();

// Only the categories that have a plan for sale, in their own order.
const shelves = computed(() =>
    props.categories.filter((item) =>
        props.plans.some((plan) => plan.category === item.value),
    ),
);
const picked = ref<string | null>(props.category);
watch(
    () => props.category,
    (value) => (picked.value = value),
);
const shelf = computed(() =>
    shelves.value.some((item) => item.value === picked.value)
        ? picked.value
        : null,
);
const shelfPlans = computed(() =>
    shelf.value === null
        ? props.plans
        : props.plans.filter((plan) => plan.category === shelf.value),
);

const soldCycles = computed(() =>
    props.cycles.filter((cycle) =>
        shelfPlans.value.some((plan) => plan.prices[cycle.value]),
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
    shelfPlans.value.flatMap((plan) => {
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

/** The lowest monthly price of a category, when it is sold by the month. */
function fromPrice(category: string): number | null {
    const amounts = props.plans
        .filter((plan) => plan.category === category)
        .map((plan) => plan.prices.monthly?.amount)
        .filter((amount): amount is number => amount !== undefined);

    return amounts.length ? Math.min(...amounts) : null;
}

function showShelf(category: string | null): void {
    picked.value = category;
    document
        .getElementById('plans')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const count = (amount: number, one: string, many: string) =>
    `${amount} ${amount === 1 ? one : many}`;

function limitLines(limits: PackageLimits): string[] {
    if (limits.cpu_cores) {
        return [
            `${limits.cpu_cores} vCPU ${limits.cpu_cores === 1 ? 'core' : 'cores'}`,
            `${formatStorage(limits.memory_mb ?? 0)} RAM`,
            `${formatStorage(limits.storage_mb)} disk`,
            limits.bandwidth_gb
                ? `${limits.bandwidth_gb} GB traffic a month`
                : 'Unlimited traffic',
            'Your own IP address',
            'Full root access',
        ];
    }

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

const paymentText = computed(() =>
    props.payment_methods.length
        ? props.payment_methods.join(', ')
        : 'the payment methods shown at checkout',
);

const features = computed(() => [
    {
        icon: LayoutDashboard,
        title: 'An easy control panel',
        text: 'Manage your websites, email accounts and databases from one clear panel.',
    },
    {
        icon: Rocket,
        title: 'Ready right after you pay',
        text: 'Pay online and your hosting is set up automatically. No waiting for a person.',
    },
    ...(props.sells_domains
        ? [
              {
                  icon: Globe,
                  title: 'Domains in the same place',
                  text: 'Register and renew your domain and change its DNS next to your hosting.',
              },
          ]
        : []),
    {
        icon: Wallet,
        title: 'Pay the way you like',
        text: `Pay with ${paymentText.value}.`,
    },
    {
        icon: MailCheck,
        title: 'Clear invoices and reminders',
        text: 'Every invoice in your account, and an email before something is due.',
    },
    {
        icon: ShieldCheck,
        title: 'A safe account',
        text: 'Protect your login with two-step verification or a passkey.',
    },
    {
        icon: TrendingUp,
        title: 'Grow when you need to',
        text: 'Move to a bigger plan from your account whenever your site grows.',
    },
]);

const steps = [
    {
        icon: ShoppingCart,
        title: 'Choose a plan',
        text: 'Pick the plan and the billing period that fit your website.',
    },
    {
        icon: CreditCard,
        title: 'Pay online',
        text: 'Create your account and pay the first invoice securely.',
    },
    {
        icon: Sparkles,
        title: 'Start building',
        text: 'Your hosting is set up and waiting in your account.',
    },
];

const questions = computed(() => [
    {
        q: 'How soon is my hosting ready?',
        a: 'When you pay online, your hosting is set up automatically. A manual payment, such as a bank transfer, is checked by our team first; your hosting starts once it is confirmed.',
    },
    {
        q: 'Which payment methods can I use?',
        a: props.payment_methods.length
            ? `You can pay with ${paymentText.value}. The methods can differ by currency; checkout shows the ones you can use.`
            : 'Checkout shows every payment method you can use for your currency.',
    },
    {
        q: 'Can I change to a bigger plan later?',
        a: 'Yes. Open your hosting in your account and choose a bigger plan. You only pay the difference for the days that are left in your billing period.',
    },
    {
        q: 'Where do I manage my hosting and invoices?',
        a: 'Everything is in your account: your hosting, domains, invoices and payments, and your login settings.',
    },
    ...(props.sells_domains
        ? [
              {
                  q: 'Can I buy a domain here too?',
                  a: 'Yes. Search for a name, see its yearly price and order it online.',
              },
          ]
        : []),
]);
</script>

<template>
    <Head title="Hosting plans" />

    <!-- Hero -->
    <section class="relative isolate overflow-hidden border-b">
        <div class="bg-glow absolute inset-0 -z-10" aria-hidden="true" />
        <div class="bg-grid absolute inset-0 -z-10" aria-hidden="true" />
        <div
            class="mx-auto grid w-full max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[1.1fr_1fr]"
        >
            <div class="text-center lg:text-left">
                <p
                    class="inline-flex max-w-full items-center gap-2 rounded-full border bg-card/70 px-3 py-1 text-sm font-medium break-words text-muted-foreground shadow-sm backdrop-blur"
                >
                    <span
                        class="size-1.5 shrink-0 animate-pulse rounded-full bg-primary"
                        aria-hidden="true"
                    />
                    {{ page.props.name }}
                </p>
                <h1
                    class="text-gradient mt-5 pb-1 text-4xl font-extrabold tracking-tight text-balance break-words sm:text-5xl lg:text-6xl"
                >
                    {{
                        page.props.tagline ||
                        'Fast, simple hosting for your website'
                    }}
                </h1>
                <p
                    class="mx-auto mt-5 max-w-xl text-lg text-pretty text-muted-foreground lg:mx-0"
                >
                    Choose a plan, pay online and get your website online.
                    Hosting, domains and invoices, all in one account.
                </p>
                <div
                    class="mt-8 flex flex-wrap justify-center gap-3 lg:justify-start"
                >
                    <Button size="lg" class="h-12 px-6 text-base" as-child>
                        <a href="#plans"
                            >See the plans <ArrowRight aria-hidden="true"
                        /></a>
                    </Button>
                    <Button
                        v-if="sells_domains"
                        size="lg"
                        variant="outline"
                        class="h-12 px-6 text-base"
                        as-child
                    >
                        <Link :href="search()">Find a domain</Link>
                    </Button>
                </div>
                <ul
                    class="mt-8 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-muted-foreground lg:justify-start"
                >
                    <li
                        v-for="point in [
                            'Set up automatically',
                            'Easy control panel',
                            'Upgrade any time',
                        ]"
                        :key="point"
                        class="flex items-center gap-2"
                    >
                        <span
                            class="flex size-5 items-center justify-center rounded-full bg-primary/10 text-primary"
                        >
                            <Check
                                class="size-3"
                                stroke-width="3"
                                aria-hidden="true"
                            />
                        </span>
                        {{ point }}
                    </li>
                </ul>
            </div>

            <!-- Domain search, or a picture of the panel when no domains are sold. -->
            <div class="relative">
                <div
                    class="absolute -inset-4 -z-10 rounded-[2rem] bg-gradient-to-br from-primary/25 via-transparent to-chart-2/20 blur-2xl"
                    aria-hidden="true"
                />
                <div
                    v-if="sells_domains"
                    class="rounded-3xl border bg-card/90 p-6 shadow-lg backdrop-blur sm:p-8"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-primary/70 text-primary-foreground shadow-md"
                        >
                            <Globe class="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 class="font-bold">Find your domain</h2>
                            <p class="text-sm text-muted-foreground">
                                Check if your name is still free.
                            </p>
                        </div>
                    </div>
                    <Form
                        v-bind="search.form()"
                        role="search"
                        class="mt-6 flex gap-2 rounded-2xl border bg-background p-1.5 shadow-sm focus-within:ring-4 focus-within:ring-ring/20"
                        v-slot="{ processing }"
                    >
                        <Input
                            name="q"
                            type="search"
                            required
                            maxlength="255"
                            placeholder="yourname.com"
                            aria-label="Domain name"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                            class="h-11 border-0 bg-transparent text-base shadow-none focus-visible:ring-0 md:text-base dark:bg-transparent"
                        />
                        <Button
                            type="submit"
                            size="lg"
                            class="h-11"
                            :disabled="processing"
                        >
                            <Search aria-hidden="true" />
                            Search
                        </Button>
                    </Form>
                    <ul
                        v-if="endings.length"
                        class="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-3"
                    >
                        <li
                            v-for="ending in endings"
                            :key="ending.tld"
                            class="rounded-xl border bg-background/60 px-3 py-2.5"
                        >
                            <p class="font-bold break-all">.{{ ending.tld }}</p>
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatMoney(ending.register, currency) }} /
                                year
                            </p>
                        </li>
                    </ul>
                    <Link
                        :href="search()"
                        class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                        >All domain prices
                        <ArrowUpRight class="size-4" aria-hidden="true"
                    /></Link>
                </div>

                <div
                    v-else
                    class="overflow-hidden rounded-3xl border bg-card shadow-lg"
                    aria-hidden="true"
                >
                    <div class="flex items-center gap-1.5 border-b px-4 py-3">
                        <span class="size-2.5 rounded-full bg-red-400/80" />
                        <span class="size-2.5 rounded-full bg-amber-400/80" />
                        <span class="size-2.5 rounded-full bg-emerald-400/80" />
                    </div>
                    <div class="grid grid-cols-[5rem_1fr] gap-4 p-5">
                        <div class="space-y-2">
                            <div
                                v-for="n in 5"
                                :key="n"
                                class="h-2.5 rounded-full bg-muted"
                                :class="n === 1 ? 'bg-primary/40' : ''"
                            />
                        </div>
                        <div class="space-y-3">
                            <div class="grid grid-cols-3 gap-3">
                                <div
                                    v-for="n in 3"
                                    :key="n"
                                    class="h-16 rounded-xl bg-gradient-to-br from-primary/15 to-muted"
                                />
                            </div>
                            <div class="h-24 rounded-xl bg-muted" />
                            <div class="h-3 w-2/3 rounded-full bg-muted" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Categories -->
    <section
        v-if="shelves.length > 1"
        class="mx-auto w-full max-w-6xl px-4 pt-16 sm:px-6 sm:pt-20"
        aria-labelledby="categories-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                Hosting for every need
            </p>
            <h2
                id="categories-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                What are you building?
            </h2>
        </div>
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="item in shelves" :key="item.value">
                <button
                    type="button"
                    class="group flex h-full w-full flex-col rounded-3xl border bg-card p-6 text-left shadow-sm transition duration-300 outline-none hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg focus-visible:ring-4 focus-visible:ring-ring/20"
                    @click="showShelf(item.value)"
                >
                    <span
                        class="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary transition group-hover:bg-primary group-hover:text-primary-foreground"
                    >
                        <component
                            :is="categoryIcons[item.value]"
                            class="size-6"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="mt-5 text-lg font-bold">{{ item.label }}</span>
                    <span class="mt-1 text-sm text-muted-foreground">{{
                        item.description
                    }}</span>
                    <span
                        class="mt-6 flex items-center justify-between border-t pt-4 text-sm"
                    >
                        <span
                            v-if="fromPrice(item.value) !== null"
                            class="text-muted-foreground"
                            >From
                            <span
                                class="font-bold text-foreground tabular-nums"
                                >{{
                                    formatMoney(
                                        fromPrice(item.value)!,
                                        currency,
                                    )
                                }}</span
                            >
                            / month</span
                        >
                        <span v-else class="text-muted-foreground"
                            >See the plans</span
                        >
                        <ArrowRight
                            class="size-4 text-primary transition-transform group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </span>
                </button>
            </li>
        </ul>
    </section>

    <!-- Plans -->
    <section
        id="plans"
        class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="plans-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                Pricing
            </p>
            <h2
                id="plans-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                {{
                    shelves.find((item) => item.value === shelf)?.label ??
                    'Plans and prices'
                }}
            </h2>
            <p class="mt-3 text-muted-foreground">
                Simple prices, no surprises. Pick how often you want to pay.
            </p>
        </div>

        <div
            v-if="!plans.length"
            class="mx-auto mt-10 flex max-w-md flex-col items-center rounded-3xl border bg-card px-6 py-12 text-center shadow-sm"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Package class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 text-muted-foreground">
                No plans are for sale right now. Please come back later.
            </p>
        </div>

        <template v-else>
            <div
                class="mt-10 mb-10 flex flex-col items-center gap-3 lg:flex-row lg:justify-center"
            >
                <div
                    v-if="shelves.length > 1"
                    class="flex max-w-full gap-1 overflow-x-auto rounded-xl border bg-muted/50 p-1"
                    role="group"
                    aria-label="Category"
                >
                    <Button
                        size="sm"
                        :variant="shelf === null ? 'default' : 'ghost'"
                        :aria-pressed="shelf === null"
                        @click="picked = null"
                        >All</Button
                    >
                    <Button
                        v-for="item in shelves"
                        :key="item.value"
                        size="sm"
                        :variant="shelf === item.value ? 'default' : 'ghost'"
                        :aria-pressed="shelf === item.value"
                        @click="picked = item.value"
                    >
                        <component
                            :is="categoryIcons[item.value]"
                            aria-hidden="true"
                        />
                        {{ item.label }}</Button
                    >
                </div>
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

            <div class="flex flex-wrap items-stretch justify-center gap-6">
                <article
                    v-for="plan in visiblePlans"
                    :key="plan.id"
                    class="group relative flex w-full max-w-md flex-col rounded-3xl border bg-card p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg sm:w-[calc(50%-0.75rem)] sm:p-8 lg:w-[calc((100%-3rem)/3)]"
                    :class="
                        plan.is_featured
                            ? 'border-primary shadow-lg ring-4 ring-primary/10'
                            : 'hover:border-primary/40'
                    "
                >
                    <span
                        v-if="plan.is_featured"
                        class="absolute -top-3 left-1/2 inline-flex -translate-x-1/2 items-center gap-1 rounded-full bg-primary px-3 py-1 text-xs font-bold whitespace-nowrap text-primary-foreground shadow-md"
                    >
                        <Sparkles class="size-3.5" aria-hidden="true" />
                        Most popular
                    </span>
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl"
                            :class="
                                plan.is_featured
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-primary/10 text-primary'
                            "
                        >
                            <component
                                :is="categoryIcons[plan.category] ?? Package"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <h3 class="text-xl font-bold break-words">
                            {{ plan.name }}
                        </h3>
                    </div>
                    <p
                        v-if="plan.description"
                        class="mt-3 text-sm break-words text-muted-foreground"
                    >
                        {{ plan.description }}
                    </p>
                    <div class="mt-6 tabular-nums">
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

                    <Button
                        size="lg"
                        class="mt-6 h-11 w-full"
                        :variant="plan.is_featured ? 'default' : 'outline'"
                        as-child
                    >
                        <Link
                            :href="
                                checkout(plan.id, {
                                    query: { currency, cycle: cycle.value },
                                })
                            "
                            :aria-label="`Order ${plan.name}`"
                            >Order now <ArrowRight aria-hidden="true"
                        /></Link>
                    </Button>

                    <ul class="mt-8 space-y-3 border-t pt-6 text-sm">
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
                </article>
            </div>
            <p
                v-if="!visiblePlans.length"
                class="text-center text-muted-foreground"
            >
                No plan in this category is sold in {{ currency }}.
            </p>
        </template>
    </section>

    <!-- Features -->
    <section
        id="features"
        class="scroll-mt-20 border-y bg-muted/30"
        aria-labelledby="features-title"
    >
        <div class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-sm font-semibold tracking-wider text-primary uppercase"
                >
                    Why {{ page.props.name }}
                </p>
                <h2
                    id="features-title"
                    class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
                >
                    Everything your website needs
                </h2>
                <p class="mt-3 text-muted-foreground">
                    Every plan comes with the tools to run your site without the
                    hassle.
                </p>
            </div>
            <ul
                class="mt-12 grid gap-4 sm:grid-cols-2"
                :class="
                    features.length > 6 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'
                "
            >
                <li
                    v-for="item in features"
                    :key="item.title"
                    class="rounded-3xl border bg-card p-6 shadow-sm transition hover:shadow-md"
                >
                    <span
                        class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-primary/70 text-primary-foreground shadow-md"
                    >
                        <component
                            :is="item.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <h3 class="mt-5 font-bold">{{ item.title }}</h3>
                    <p class="mt-1.5 text-sm text-muted-foreground">
                        {{ item.text }}
                    </p>
                </li>
            </ul>
        </div>
    </section>

    <!-- How it works -->
    <section
        class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="steps-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                How it works
            </p>
            <h2
                id="steps-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                Online in three steps
            </h2>
        </div>
        <ol class="relative mt-12 grid gap-6 md:grid-cols-3">
            <div
                class="absolute top-7 right-[16%] left-[16%] hidden h-px bg-gradient-to-r from-transparent via-border to-transparent md:block"
                aria-hidden="true"
            />
            <li
                v-for="(step, index) in steps"
                :key="step.title"
                class="relative flex flex-col items-center text-center"
            >
                <span
                    class="relative flex size-14 items-center justify-center rounded-2xl border bg-card text-primary shadow-md"
                >
                    <component
                        :is="step.icon"
                        class="size-6"
                        aria-hidden="true"
                    />
                    <span
                        class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >{{ index + 1 }}</span
                    >
                </span>
                <h3 class="mt-5 text-lg font-bold">{{ step.title }}</h3>
                <p class="mt-1.5 max-w-xs text-sm text-muted-foreground">
                    {{ step.text }}
                </p>
            </li>
        </ol>
    </section>

    <!-- Payment methods -->
    <section
        v-if="payment_methods.length"
        class="mx-auto w-full max-w-6xl px-4 sm:px-6"
        aria-labelledby="pay-title"
    >
        <div
            class="flex flex-col items-center gap-4 rounded-3xl border bg-card px-6 py-6 shadow-sm sm:flex-row sm:justify-between"
        >
            <h2 id="pay-title" class="flex items-center gap-2 font-semibold">
                <ShieldCheck class="size-5 text-primary" aria-hidden="true" />
                Secure payment with
            </h2>
            <ul class="flex flex-wrap justify-center gap-2">
                <li
                    v-for="method in payment_methods"
                    :key="method"
                    class="rounded-lg border bg-background px-3 py-1.5 text-sm font-medium"
                >
                    {{ method }}
                </li>
            </ul>
        </div>
    </section>

    <!-- FAQ -->
    <section
        id="faq"
        class="mx-auto w-full max-w-3xl scroll-mt-20 px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="faq-title"
    >
        <div class="text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                Help
            </p>
            <h2
                id="faq-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                Questions and answers
            </h2>
        </div>
        <div class="mt-10 space-y-3">
            <details
                v-for="(item, index) in questions"
                :key="item.q"
                class="group rounded-2xl border bg-card shadow-sm open:shadow-md"
                :open="index === 0"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-2xl px-5 py-4 font-semibold outline-none focus-visible:ring-4 focus-visible:ring-ring/20 [&::-webkit-details-marker]:hidden"
                >
                    {{ item.q }}
                    <ChevronDown
                        class="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <p
                    class="px-5 pb-5 text-sm leading-relaxed text-muted-foreground"
                >
                    {{ item.a }}
                </p>
            </details>
        </div>
    </section>

    <!-- Call to action -->
    <section class="mx-auto w-full max-w-6xl px-4 pb-20 sm:px-6">
        <div
            class="relative isolate overflow-hidden rounded-[2rem] bg-[oklch(0.2_0.04_275)] px-6 py-14 text-center text-white shadow-lg sm:px-12"
        >
            <div
                class="absolute inset-0 -z-10 opacity-90"
                style="
                    background:
                        radial-gradient(
                            60% 80% at 0% 0%,
                            color-mix(
                                in oklab,
                                var(--primary) 60%,
                                transparent
                            ),
                            transparent 70%
                        ),
                        radial-gradient(
                            50% 70% at 100% 100%,
                            color-mix(
                                in oklab,
                                var(--chart-2) 40%,
                                transparent
                            ),
                            transparent 70%
                        );
                "
                aria-hidden="true"
            />
            <h2
                class="mx-auto max-w-2xl text-3xl font-extrabold tracking-tight text-balance sm:text-4xl"
            >
                Ready to put your website online?
            </h2>
            <p class="mx-auto mt-3 max-w-xl text-white/75">
                Pick a plan in a minute. Your hosting is set up as soon as you
                pay.
            </p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <Button
                    size="lg"
                    class="h-12 bg-white px-6 text-base text-neutral-900 hover:bg-white/90"
                    as-child
                >
                    <a href="#plans"
                        >Get started <ArrowRight aria-hidden="true"
                    /></a>
                </Button>
                <Button
                    size="lg"
                    variant="outline"
                    class="h-12 border-white/25 bg-white/10 px-6 text-base text-white hover:bg-white/20 hover:text-white dark:border-white/25 dark:bg-white/10"
                    as-child
                >
                    <Link
                        :href="page.props.auth.user ? dashboard() : register()"
                        >{{
                            page.props.auth.user
                                ? 'Go to your dashboard'
                                : 'Create an account'
                        }}</Link
                    >
                </Button>
            </div>
        </div>
    </section>
</template>
