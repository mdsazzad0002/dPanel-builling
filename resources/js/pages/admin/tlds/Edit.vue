<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import FormSection from '@/components/admin/FormSection.vue';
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
import { edit as domainSettings } from '@/routes/admin/domain-settings';
import { destroy, index, store, update } from '@/routes/admin/tlds';

type Prices = { register: string; renew: string; transfer: string };

const props = defineProps<{
    tld: {
        id: number;
        name: string;
        registrar: string;
        max_years: number;
        is_active: boolean;
        sort_order: number;
        prices: Partial<Record<string, Prices>>;
        is_used: boolean;
    } | null;
    registrars: { key: string; name: string; is_enabled: boolean }[];
    /** The main one, and those that follow from a rate. */
    currency: string;
    other_currencies: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Domain prices', href: index() }] },
});

const title = props.tld ? `Edit .${props.tld.name}` : 'Add ending';
const action = props.tld ? update.form(props.tld.id) : store.form();

const actions: { key: keyof Prices; label: string }[] = [
    { key: 'register', label: 'Register' },
    { key: 'renew', label: 'Renew' },
    { key: 'transfer', label: 'Transfer (optional)' },
];

const registrar = ref(props.tld?.registrar ?? '');
const chosen = computed(() =>
    props.registrars.find((item) => item.key === registrar.value),
);

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            :title="title"
            description="Where it is registered, and what one year costs"
        />
        <div class="space-y-6">
            <Form
                v-bind="action"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <FormSection
                    title="Registration"
                    description="Where paid orders go."
                >
                    <div v-if="!tld" class="grid gap-2">
                        <Label for="name">Ending</Label>
                        <Input
                            id="name"
                            name="name"
                            class="sm:max-w-xs"
                            placeholder=".com"
                            required
                            maxlength="64"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                        />
                        <p class="text-sm text-muted-foreground">
                            Like .com or .com.bd. It cannot be changed later.
                        </p>
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="registrar">Registrar</Label>
                        <select
                            id="registrar"
                            v-model="registrar"
                            name="registrar"
                            required
                            :class="control"
                        >
                            <option value="" disabled>
                                Choose a registrar
                            </option>
                            <option
                                v-if="registrar && !chosen"
                                :value="registrar"
                                disabled
                            >
                                {{ registrar }} (no longer there)
                            </option>
                            <option
                                v-for="item in registrars"
                                :key="item.key"
                                :value="item.key"
                            >
                                {{ item.name
                                }}{{ item.is_enabled ? '' : ' (switched off)' }}
                            </option>
                        </select>
                        <p
                            v-if="chosen && !chosen.is_enabled"
                            class="text-sm text-amber-700 dark:text-amber-300"
                        >
                            This registrar is switched off, so the ending is not
                            for sale until you turn it on in
                            <Link
                                :href="domainSettings()"
                                class="underline underline-offset-4"
                                >Domain settings</Link
                            >.
                        </p>
                        <p v-else class="text-sm text-muted-foreground">
                            {{
                                tld
                                    ? 'A change counts for new orders. Domains you already have stay where they are.'
                                    : 'With "By hand", your staff register each domain themselves.'
                            }}
                        </p>
                        <InputError :message="errors.registrar" />
                    </div>

                    <div class="grid content-start gap-2">
                        <Label for="max_years">Most years in one order</Label>
                        <Input
                            id="max_years"
                            name="max_years"
                            type="number"
                            min="1"
                            max="10"
                            required
                            :default-value="tld?.max_years ?? 10"
                        />
                        <InputError :message="errors.max_years" />
                    </div>
                </FormSection>
                <FormSection
                    title="Prices for one year"
                    description="Without tax. Leave Transfer empty if you do not take transfers."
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
                    <InputError class="mt-3" :message="errors.prices" />
                    <div>
                        <fieldset class="py-5 first:pt-0 last:pb-0">
                            <legend class="sr-only">{{ currency }}</legend>
                            <div
                                class="grid gap-4 sm:grid-cols-[3rem_repeat(3,minmax(0,1fr))]"
                            >
                                <span
                                    class="text-sm font-semibold sm:pt-8"
                                    aria-hidden="true"
                                    >{{ currency }}</span
                                >
                                <div
                                    v-for="item in actions"
                                    :key="item.key"
                                    class="grid content-start gap-2"
                                >
                                    <Label
                                        :for="`${currency}-${item.key}`"
                                        class="font-normal text-muted-foreground"
                                        >{{ item.label }}</Label
                                    >
                                    <Input
                                        :id="`${currency}-${item.key}`"
                                        :name="`prices[${currency}][${item.key}]`"
                                        :default-value="
                                            tld?.prices[currency]?.[item.key]
                                        "
                                        class="tabular-nums"
                                        inputmode="decimal"
                                        autocomplete="off"
                                    />
                                    <InputError
                                        :message="
                                            errors[
                                                `prices.${currency}.${item.key}`
                                            ]
                                        "
                                    />
                                </div>
                            </div>
                        </fieldset>
                    </div>
                </FormSection>
                <FormSection
                    title="In the store"
                    description="Where it stands, and if it is for sale."
                >
                    <div class="grid content-start gap-2">
                        <Label for="sort_order">Position in the store</Label>
                        <Input
                            id="sort_order"
                            name="sort_order"
                            type="number"
                            min="0"
                            max="10000"
                            :default-value="tld?.sort_order ?? 0"
                        />
                        <p class="text-sm text-muted-foreground">
                            The lowest number comes first.
                        </p>
                        <InputError :message="errors.sort_order" />
                    </div>
                    <div>
                        <Label class="flex items-start gap-3" for="is_active">
                            <Checkbox
                                id="is_active"
                                name="is_active"
                                :default-value="tld?.is_active ?? true"
                            />
                            <span class="grid gap-1.5">
                                For sale
                                <span
                                    class="text-sm leading-normal font-normal text-muted-foreground"
                                    >When off, nobody can order it, but
                                    customers can still renew their
                                    domains.</span
                                >
                            </span>
                        </Label>
                        <InputError class="mt-2" :message="errors.is_active" />
                    </div>
                </FormSection>
                <div class="flex justify-end gap-2">
                    <Button variant="outline" as-child
                        ><Link :href="index()">Cancel</Link></Button
                    >
                    <Button type="submit" :disabled="processing">{{
                        tld ? 'Save' : 'Add ending'
                    }}</Button>
                </div>
            </Form>
            <FormSection
                v-if="tld"
                title="Delete"
                :description="
                    tld.is_used ? undefined : 'No domain uses it, so it can go.'
                "
            >
                <p v-if="tld.is_used" class="text-sm text-muted-foreground">
                    Not possible: domains or open orders use it, and renewals
                    need its price. To stop selling it, turn off "For sale".
                </p>
                <div v-else>
                    <Dialog>
                        <DialogTrigger as-child>
                            <Button
                                variant="outline"
                                class="text-destructive hover:text-destructive dark:text-red-400"
                                >Delete ending</Button
                            >
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>Delete .{{ tld.name }}?</DialogTitle>
                            <DialogDescription>
                                The ending and its prices are deleted.
                            </DialogDescription>
                            <Form
                                v-bind="destroy.form(tld.id)"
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
                                        >Delete ending</Button
                                    >
                                </DialogFooter>
                            </Form>
                        </DialogContent>
                    </Dialog>
                </div>
            </FormSection>
        </div>
    </div>
</template>
