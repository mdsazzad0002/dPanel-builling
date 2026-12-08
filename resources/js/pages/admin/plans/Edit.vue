<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PlanController from '@/actions/App/Http/Controllers/Admin/PlanController';
import Heading from '@/components/Heading.vue';
import FormSection from '@/components/admin/FormSection.vue';
import PlanAccess from '@/components/admin/PlanAccess.vue';
import PlanLimits from '@/components/admin/PlanLimits.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cycleLabels } from '@/lib/format';
import { index } from '@/routes/admin/plans';
import { index as serversIndex } from '@/routes/admin/servers';

const props = defineProps<{
    plan: {
        id: number;
        name: string;
        description: string | null;
        /** Empty when its limits are set here. */
        package_slug: string;
        limits: Record<string, number | boolean> | null;
        access: { role: string; permissions: string[] } | null;
        category: string;
        features: string;
        is_public: boolean;
        is_featured: boolean;
        sort_order: number;
        server_ids: number[];
        prices: Partial<
            Record<
                string,
                Partial<Record<string, { amount: string; setup_fee: string }>>
            >
        >;
    } | null;
    servers: {
        id: number;
        name: string;
        /** A dPanel server; the packages of a VPS are made on its server page. */
        takes_limits: boolean;
        packages: { slug: string; name: string }[];
    }[];
    categories: { value: string; label: string; description: string }[];
    /** What a plan may give to each kind of account. */
    permissions: Record<string, string[]>;
    /** The main one, and those that follow from a rate. */
    currency: string;
    other_currencies: string[];
    cycles: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Plans', href: index() }] },
});

const title = props.plan ? `Edit ${props.plan.name}` : 'Add plan';
const action = props.plan
    ? PlanController.update.form(props.plan.id)
    : PlanController.store.form();

const packageSlug = ref(props.plan?.package_slug ?? '');
const packages = computed(() => {
    const names = new Map<string, string>();
    props.servers.forEach((server) =>
        server.packages.forEach((item) => names.set(item.slug, item.name)),
    );

    return [...names].map(([slug, name]) => ({ slug, name }));
});
const packageIsGone = computed(
    () =>
        packageSlug.value !== '' &&
        !packages.value.some((item) => item.slug === packageSlug.value),
);
const canSetLimits = props.servers.some((server) => server.takes_limits);
const matchingServers = computed(() =>
    props.servers.filter((server) =>
        packageSlug.value === ''
            ? server.takes_limits
            : server.packages.some((item) => item.slug === packageSlug.value),
    ),
);

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            :title="title"
            description="What you sell: its limits, its servers and its prices"
        />
        <div class="space-y-6">
            <p
                v-if="!packages.length && !canSetLimits"
                class="rounded-lg border border-amber-600/30 bg-amber-600/10 p-4 text-sm"
            >
                Nothing to sell on yet. Add a dPanel server, or a Proxmox server
                with a package, under
                <Link :href="serversIndex()" class="underline">Servers</Link>
                first.
            </p>
            <Form
                v-bind="action"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <FormSection
                    title="Plan"
                    description="What visitors read first. Each category is its own section on the home page."
                >
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="name">Name</Label>
                            <Input
                                id="name"
                                name="name"
                                :default-value="plan?.name"
                                required
                                maxlength="100"
                            />
                            <InputError :message="errors.name" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="category">Category in the store</Label>
                            <select
                                id="category"
                                name="category"
                                :class="control"
                            >
                                <option
                                    v-for="item in categories"
                                    :key="item.value"
                                    :value="item.value"
                                    :selected="
                                        (plan?.category ?? 'shared') ===
                                        item.value
                                    "
                                >
                                    {{ item.label }}
                                </option>
                            </select>
                            <InputError :message="errors.category" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="description"
                            >Short description (optional)</Label
                        >
                        <Input
                            id="description"
                            name="description"
                            :default-value="plan?.description ?? undefined"
                            maxlength="255"
                        />
                        <InputError :message="errors.description" />
                    </div>
                </FormSection>
                <FormSection
                    title="Hosting"
                    description="The limits are set here and sent to the servers by themselves. The store shows them."
                >
                    <div class="grid gap-2">
                        <Label for="package_slug">Limits</Label>
                        <select
                            id="package_slug"
                            v-model="packageSlug"
                            name="package_slug"
                            :required="!canSetLimits"
                            :class="control"
                        >
                            <option value="" :disabled="!canSetLimits">
                                {{
                                    canSetLimits
                                        ? 'Set them here'
                                        : 'Choose a package'
                                }}
                            </option>
                            <option v-if="packageIsGone" :value="packageSlug">
                                {{ packageSlug }} (no longer on any server)
                            </option>
                            <option
                                v-for="item in packages"
                                :key="item.slug"
                                :value="item.slug"
                            >
                                Package on the server: {{ item.name }} ({{
                                    item.slug
                                }})
                            </option>
                        </select>
                        <p v-if="plan" class="text-sm text-muted-foreground">
                            {{
                                packageSlug !== plan.package_slug
                                    ? 'Hosting that was already sold keeps the package it has now.'
                                    : packageSlug === ''
                                      ? 'A change also counts for hosting that was already sold.'
                                      : ''
                            }}
                        </p>
                        <InputError :message="errors.package_slug" />
                    </div>
                    <PlanLimits
                        v-if="packageSlug === '' && canSetLimits"
                        :limits="plan?.limits ?? null"
                        :errors="errors"
                    />
                    <PlanAccess
                        v-if="packageSlug === '' && canSetLimits"
                        :access="plan?.access ?? null"
                        :permissions="permissions"
                        :errors="errors"
                    />
                    <fieldset v-if="matchingServers.length" class="space-y-2">
                        <legend class="mb-2 text-sm font-medium">
                            Servers that may host it
                        </legend>
                        <label
                            v-for="server in matchingServers"
                            :key="server.id"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                name="server_ids[]"
                                :value="server.id"
                                :checked="
                                    plan?.server_ids.includes(server.id) ?? true
                                "
                                class="size-4 accent-primary"
                            />
                            {{ server.name }}
                        </label>
                    </fieldset>
                    <InputError :message="errors.server_ids" />
                </FormSection>
                <FormSection
                    title="Prices"
                    description="For the whole cycle. Leave it empty if that cycle is not sold."
                >
                    <template #intro
                        ><p
                            v-if="other_currencies.length"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            In {{ other_currencies.join(', ') }} the price
                            follows from the rate under Settings, Currencies.
                        </p></template
                    >
                    <div>
                        <div
                            class="mb-2 grid grid-cols-3 gap-3 text-xs text-muted-foreground"
                        >
                            <span class="text-sm font-medium text-foreground">{{
                                currency
                            }}</span>
                            <span>Price</span>
                            <span>Setup fee</span>
                        </div>
                        <div
                            v-for="cycle in cycles"
                            :key="cycle"
                            class="mb-3 last:mb-0"
                        >
                            <div class="grid grid-cols-3 items-center gap-3">
                                <span class="text-sm">{{
                                    cycleLabels[cycle]
                                }}</span>
                                <Input
                                    :name="`prices[${currency}][${cycle}][amount]`"
                                    :aria-label="`${currency} ${cycleLabels[cycle]} price`"
                                    :default-value="
                                        plan?.prices[currency]?.[cycle]?.amount
                                    "
                                    inputmode="decimal"
                                />
                                <Input
                                    :name="`prices[${currency}][${cycle}][setup_fee]`"
                                    :aria-label="`${currency} ${cycleLabels[cycle]} setup fee`"
                                    :default-value="
                                        plan?.prices[currency]?.[cycle]
                                            ?.setup_fee
                                    "
                                    inputmode="decimal"
                                />
                            </div>
                            <InputError
                                :message="
                                    errors[
                                        `prices.${currency}.${cycle}.amount`
                                    ] ??
                                    errors[
                                        `prices.${currency}.${cycle}.setup_fee`
                                    ]
                                "
                            />
                        </div>
                    </div>
                </FormSection>
                <FormSection
                    title="In the store"
                    description="How the plan looks there, and if it is for sale."
                >
                    <div class="grid gap-2">
                        <Label for="features">Extra features, one a line</Label>
                        <textarea
                            id="features"
                            name="features"
                            rows="4"
                            :class="control"
                            :value="plan?.features"
                            placeholder="Free SSL"
                        ></textarea>
                        <InputError :message="errors.features" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="sort_order">Position in the store</Label>
                        <Input
                            id="sort_order"
                            name="sort_order"
                            type="number"
                            min="0"
                            class="w-32"
                            :default-value="plan?.sort_order ?? 0"
                        />
                        <InputError :message="errors.sort_order" />
                    </div>
                    <div>
                        <Label class="flex items-center gap-2" for="is_public">
                            <Checkbox
                                id="is_public"
                                name="is_public"
                                :default-value="plan?.is_public ?? false"
                            />
                            Show in the store
                        </Label>
                        <InputError class="mt-2" :message="errors.is_public" />
                    </div>
                    <div>
                        <Label
                            class="flex items-center gap-2"
                            for="is_featured"
                        >
                            <Checkbox
                                id="is_featured"
                                name="is_featured"
                                :default-value="plan?.is_featured ?? false"
                            />
                            Mark as most popular
                        </Label>
                        <p class="mt-1 ml-6 text-sm text-muted-foreground">
                            The store shows it with a badge and a coloured
                            border.
                        </p>
                        <InputError
                            class="mt-2"
                            :message="errors.is_featured"
                        />
                    </div>
                </FormSection>
                <div class="flex justify-end gap-2">
                    <Button variant="outline" as-child
                        ><Link :href="index()">Cancel</Link></Button
                    >
                    <Button type="submit" :disabled="processing">Save</Button>
                </div>
            </Form>
            <FormSection
                v-if="plan"
                title="Delete"
                description="To only stop selling it, hide it from the store."
                ><div>
                    <Dialog>
                        <DialogTrigger as-child>
                            <Button
                                variant="outline"
                                class="text-destructive hover:text-destructive dark:text-red-400"
                                >Delete plan</Button
                            >
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>Delete {{ plan.name }}?</DialogTitle>
                            <DialogDescription>
                                The plan and its prices are deleted. Hosting
                                that was sold keeps its limits. To only stop
                                selling it, hide it from the store.
                            </DialogDescription>
                            <Form
                                v-bind="PlanController.destroy.form(plan.id)"
                                v-slot="{ processing }"
                            >
                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button
                                            variant="secondary"
                                            type="button"
                                            >Cancel</Button
                                        >
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        :disabled="processing"
                                        >Delete plan</Button
                                    >
                                </DialogFooter>
                            </Form>
                        </DialogContent>
                    </Dialog>
                </div></FormSection
            >
        </div>
    </div>
</template>
