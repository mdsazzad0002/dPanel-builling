<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Globe, Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney } from '@/lib/format';
import { home } from '@/routes';
import { search } from '@/routes/domains';
import { show as order } from '@/routes/domains/order';
import type { Availability } from '@/types/domain';

type Price = { register: number; renew: number; transfer: number | null };
type Result = {
    name: string;
    availability: Availability;
    /** Null when it is not sold in this currency. */
    price: Price | null;
};

const props = defineProps<{
    q: string;
    is_valid: boolean;
    is_other_ending: boolean;
    exact: Result | null;
    others: Result[];
    has_more: boolean;
    prices: (Price & { tld: string })[];
    currency: string;
    currencies: string[];
    sells_domains: boolean;
}>();

const looks: Record<Availability, { label: string; tone: string }> = {
    available: {
        label: 'Available',
        tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    likely: {
        label: 'Probably available',
        tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    },
    taken: { label: 'Taken', tone: 'bg-muted text-muted-foreground' },
    unknown: {
        label: 'Could not check',
        tone: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    },
};

/** What can be ordered, and for how much. */
function offer(result: Result) {
    const { availability, price } = result;

    if (!price || availability === 'unknown') {
        return null;
    }

    if (availability !== 'taken') {
        return { action: 'register', amount: price.register };
    }

    return price.transfer === null
        ? null
        : { action: 'transfer', amount: price.transfer };
}

const explanation = ({ availability, price }: Result): string =>
    ({
        available: 'Nobody has this domain yet.',
        likely: 'It looks free, but we can only be sure after we check it by hand. We do that after your order.',
        taken:
            price && price.transfer !== null
                ? 'Somebody already has this domain. If it is yours, you can transfer it to us.'
                : 'Somebody already has this domain. Try another name or ending.',
        unknown:
            'We could not find out if this domain is free. Please try again later.',
    })[availability];

const orderLink = (result: Result) =>
    order({
        query: {
            name: result.name,
            action: offer(result)?.action,
            currency: props.currency,
        },
    });
</script>

<template>
    <Head :title="q ? `Domains: ${q}` : 'Domains'" />

    <section class="border-b bg-primary/5">
        <div
            class="mx-auto w-full max-w-3xl px-4 text-center sm:px-6"
            :class="q ? 'py-8 sm:py-12' : 'py-14 sm:py-20'"
        >
            <h1
                class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                :class="{ 'lg:text-5xl': !q }"
            >
                Find your domain
            </h1>
            <p
                v-if="!q && sells_domains"
                class="mx-auto mt-4 max-w-xl text-lg text-pretty text-muted-foreground"
            >
                Type the name you want, with or without an ending.
            </p>

            <Form
                v-if="sells_domains"
                v-bind="search.form()"
                role="search"
                class="mt-6 flex gap-2 rounded-2xl border bg-card p-2 shadow-sm sm:mt-8"
                v-slot="{ processing }"
            >
                <Input
                    :key="q"
                    v-focus="!q"
                    name="q"
                    type="search"
                    required
                    maxlength="255"
                    :default-value="q"
                    placeholder="example.com"
                    aria-label="Domain name"
                    autocapitalize="none"
                    autocomplete="off"
                    spellcheck="false"
                    class="h-10 border-0 bg-transparent text-base shadow-none md:text-base dark:bg-transparent"
                />
                <Button type="submit" size="lg" :disabled="processing">
                    <Spinner v-if="processing" />
                    <Search v-else aria-hidden="true" />
                    Search
                </Button>
            </Form>
        </div>
    </section>

    <div class="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
        <div
            v-if="!sells_domains"
            class="mx-auto flex max-w-md flex-col items-center rounded-2xl border bg-card px-6 py-12 text-center shadow-sm"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10"
            >
                <Globe class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 text-muted-foreground">
                No domains are for sale right now. Please come back later.
            </p>
            <Button variant="outline" class="mt-6" as-child>
                <Link :href="home()">See our hosting plans</Link>
            </Button>
        </div>

        <template v-else>
            <p
                v-if="!is_valid"
                role="alert"
                class="mb-8 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
            >
                This cannot be a domain name. Use at least two letters (a to z),
                numbers or hyphens, like my-shop or my-shop.com.
            </p>
            <p
                v-else-if="is_other_ending"
                class="mb-8 rounded-xl border bg-muted/50 px-4 py-3 text-sm break-words text-muted-foreground"
            >
                We do not sell this ending. Here is the name with the endings
                that we have.
            </p>

            <div
                v-if="currencies.length > 1"
                class="mb-6 flex justify-center sm:justify-end"
            >
                <div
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
                            :href="
                                search({
                                    query: {
                                        q: q || undefined,
                                        currency: item,
                                    },
                                })
                            "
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

            <section
                v-if="exact"
                aria-labelledby="exact-name"
                class="mb-10 rounded-2xl border bg-card p-6 shadow-sm sm:p-8"
                :class="{
                    'border-primary/40':
                        exact.price &&
                        ['available', 'likely'].includes(exact.availability),
                }"
            >
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-current/20 ring-inset"
                    :class="looks[exact.availability].tone"
                >
                    <span
                        class="size-1.5 rounded-full bg-current"
                        aria-hidden="true"
                    ></span>
                    {{ looks[exact.availability].label }}
                </span>
                <h2
                    id="exact-name"
                    class="mt-3 text-2xl font-semibold tracking-tight break-all sm:text-3xl"
                >
                    {{ exact.name }}
                </h2>
                <p class="mt-2 text-pretty text-muted-foreground">
                    {{ explanation(exact) }}
                </p>
                <div
                    v-if="offer(exact)"
                    class="mt-6 flex flex-wrap items-end justify-between gap-4 border-t pt-6"
                >
                    <div class="tabular-nums">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span class="text-3xl font-semibold tracking-tight">
                                {{
                                    formatMoney(
                                        offer(exact)?.amount ?? 0,
                                        currency,
                                    )
                                }}
                            </span>
                            <span class="text-sm text-muted-foreground">
                                {{
                                    exact.availability === 'taken'
                                        ? 'for the transfer'
                                        : 'for the first year'
                                }}
                            </span>
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Renewal:
                            {{ formatMoney(exact.price?.renew ?? 0, currency) }}
                            a year
                        </p>
                    </div>
                    <Button
                        size="lg"
                        class="w-full sm:w-auto"
                        :variant="
                            exact.availability === 'taken'
                                ? 'outline'
                                : 'default'
                        "
                        as-child
                    >
                        <Link :href="orderLink(exact)">{{
                            exact.availability === 'taken'
                                ? 'Transfer it to us'
                                : 'Order this domain'
                        }}</Link>
                    </Button>
                </div>
                <p
                    v-else-if="!exact.price && exact.availability !== 'taken'"
                    class="mt-4 text-sm"
                >
                    It is not sold in {{ currency }}. Choose another currency to
                    order it.
                </p>
            </section>

            <section v-if="others.length" aria-labelledby="others">
                <h2 id="others" class="text-lg font-medium">
                    {{ exact ? 'Other endings' : 'Choose an ending' }}
                </h2>
                <ul
                    class="mt-4 divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <li
                        v-for="item in others"
                        :key="item.name"
                        class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-4 transition-colors hover:bg-muted/40 sm:flex-nowrap sm:px-6"
                    >
                        <div class="min-w-0 basis-full sm:flex-1 sm:basis-0">
                            <p class="font-medium break-all">{{ item.name }}</p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-medium"
                                    :class="looks[item.availability].tone"
                                    >{{ looks[item.availability].label }}</span
                                >
                                <span
                                    v-if="item.availability === 'likely'"
                                    class="ml-2"
                                    >We check it after your order</span
                                >
                                <span
                                    v-else-if="item.availability === 'unknown'"
                                    class="ml-2"
                                    >Try again later</span
                                >
                            </p>
                        </div>
                        <template v-if="offer(item)">
                            <div class="flex-1 tabular-nums sm:text-right">
                                <p class="font-semibold">
                                    {{
                                        formatMoney(
                                            offer(item)?.amount ?? 0,
                                            currency,
                                        )
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Renewal
                                    {{
                                        formatMoney(
                                            item.price?.renew ?? 0,
                                            currency,
                                        )
                                    }}
                                </p>
                            </div>
                            <Button
                                class="w-24 shrink-0"
                                :variant="
                                    item.availability === 'taken'
                                        ? 'ghost'
                                        : 'outline'
                                "
                                as-child
                            >
                                <Link
                                    :href="orderLink(item)"
                                    :aria-label="`${item.availability === 'taken' ? 'Transfer' : 'Order'} ${item.name}`"
                                    >{{
                                        item.availability === 'taken'
                                            ? 'Transfer'
                                            : 'Order'
                                    }}</Link
                                >
                            </Button>
                        </template>
                    </li>
                </ul>
            </section>

            <section v-if="prices.length" aria-labelledby="prices">
                <h2 id="prices" class="text-lg font-medium">Prices</h2>
                <div
                    class="mt-4 overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <table class="w-full text-sm tabular-nums">
                        <thead class="border-b bg-muted/50 text-left">
                            <tr
                                class="[&_th]:px-3 [&_th]:py-3 [&_th]:font-medium sm:[&_th]:px-6"
                            >
                                <th scope="col">Ending</th>
                                <th scope="col" class="text-right">
                                    First year
                                </th>
                                <th scope="col" class="text-right">Renewal</th>
                                <th scope="col" class="text-right">Transfer</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="item in prices"
                                :key="item.tld"
                                class="transition-colors hover:bg-muted/40 [&_td]:px-3 [&_td]:py-3 [&_td]:text-right sm:[&_td]:px-6"
                            >
                                <th
                                    scope="row"
                                    class="px-3 py-3 text-left text-base font-medium break-all sm:px-6"
                                >
                                    .{{ item.tld }}
                                </th>
                                <td class="font-medium">
                                    {{ formatMoney(item.register, currency) }}
                                </td>
                                <td class="text-muted-foreground">
                                    {{ formatMoney(item.renew, currency) }}
                                </td>
                                <td class="text-muted-foreground">
                                    <template v-if="item.transfer !== null">{{
                                        formatMoney(item.transfer, currency)
                                    }}</template>
                                    <template v-else
                                        ><span aria-hidden="true">–</span
                                        ><span class="sr-only"
                                            >Not possible</span
                                        ></template
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <p class="mt-4 text-sm text-pretty text-muted-foreground">
                Prices are for one year, without tax.
                <template v-if="has_more">
                    We have more endings than these: search for the whole name
                    to check another one.
                    <Link
                        :href="search()"
                        class="rounded-sm underline underline-offset-4 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >See all endings</Link
                    >
                </template>
            </p>
        </template>
    </div>
</template>
