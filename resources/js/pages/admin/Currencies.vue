<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import CurrencyRateInputs from '@/components/CurrencyRateInputs.vue';
import FormSection from '@/components/admin/FormSection.vue';
import SettingCard from '@/components/admin/SettingCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { currencyName } from '@/lib/format';
import { edit as paymentSettings } from '@/routes/admin/billing';
import {
    destroy,
    index,
    main as makeMain,
    store,
    update,
} from '@/routes/admin/currencies';

const props = defineProps<{
    main: { code: string; gateways: string[] };
    rates: {
        code: string;
        rate: string;
        is_active: boolean;
        gateways: string[];
    }[];
    available: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: index() }] },
});

const added = ref('');

function switchMain(code: string): void {
    if (
        confirm(
            `Make ${code} the main currency? All prices are converted from ${props.main.code} to ${code} and rounded.`,
        )
    ) {
        router.post(makeMain(code), {}, { preserveScroll: true });
    }
}

function remove(code: string): void {
    if (confirm(`Remove ${code}?`)) {
        router.delete(destroy(code), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Currencies" />

    <div class="space-y-6">
        <FormSection
            title="Main currency"
            description="You enter all prices in it."
        >
            <p class="font-medium">
                {{ main.code }}, {{ currencyName(main.code) }}
            </p>
            <div class="-mt-4">
                <p class="mt-2 text-sm text-muted-foreground">
                    <template v-if="main.gateways.length"
                        >Paid with: {{ main.gateways.join(', ') }}</template
                    >
                    <span v-else class="text-destructive"
                        >No way to pay takes {{ main.code }}.</span
                    >
                </p>
                <p
                    v-if="!rates.length"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    It is the only one, so visitors see no choice of currency.
                </p>
            </div>
        </FormSection>
        <FormSection
            title="Other currencies"
            description="Prices follow from the rate. Invoices and hosting that customers already have keep their amount."
        >
            <div v-if="rates.length" class="space-y-3">
                <SettingCard
                    v-for="item in rates"
                    :key="item.code"
                    :title="`${item.code}, ${currencyName(item.code)}`"
                    :description="
                        item.gateways.length
                            ? `Paid with: ${item.gateways.join(', ')}`
                            : 'No way to pay takes it, so customers cannot pay in it.'
                    "
                >
                    <template #status>
                        <StatusPill v-if="!item.is_active" tone="gray"
                            >Off</StatusPill
                        >
                        <StatusPill v-else-if="!item.gateways.length" tone="red"
                            >Cannot be paid</StatusPill
                        >
                        <StatusPill v-else tone="green">On</StatusPill>
                    </template>
                    <Form
                        v-bind="update.form(item.code)"
                        class="space-y-5"
                        :options="{ preserveScroll: true }"
                        v-slot="{ errors, processing }"
                    >
                        <CurrencyRateInputs
                            :code="item.code"
                            :main="main.code"
                            :rate="item.rate"
                        />
                        <InputError :message="errors.rate" />
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"
                                class="size-4 accent-primary"
                                :checked="item.is_active"
                            />
                            Visitors can choose it
                        </label>

                        <div class="flex flex-wrap gap-2">
                            <Button type="submit" :disabled="processing"
                                >Save</Button
                            >
                            <Button
                                type="button"
                                variant="outline"
                                @click="switchMain(item.code)"
                                >Make it the main currency</Button
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                :aria-label="`Remove ${item.code}`"
                                @click="remove(item.code)"
                                >Remove</Button
                            >
                        </div>
                    </Form>
                </SettingCard>
            </div>
            <Form
                v-bind="store.form()"
                class="space-y-5"
                :options="{ preserveScroll: true }"
                v-slot="{ errors, processing }"
                @success="added = ''"
            >
                <div class="grid gap-2">
                    <Label for="code">Add a currency</Label>
                    <select
                        id="code"
                        v-model="added"
                        name="code"
                        required
                        class="w-full rounded-2xl border border-input bg-card px-3 py-2 text-sm shadow-sm dark:bg-input/30"
                    >
                        <option value="" disabled>Choose</option>
                        <option
                            v-for="code in available"
                            :key="code"
                            :value="code"
                        >
                            {{ code }}, {{ currencyName(code) }}
                        </option>
                    </select>
                    <InputError :message="errors.code" />
                </div>
                <template v-if="added">
                    <CurrencyRateInputs
                        :key="added"
                        :code="added"
                        :main="main.code"
                    />
                    <InputError :message="errors.rate" />
                    <Button type="submit" :disabled="processing">Add</Button>
                </template>
            </Form>
            <p class="text-sm text-muted-foreground">
                Which way to pay takes which currency is under
                <Link
                    :href="paymentSettings()"
                    class="font-medium text-primary hover:underline"
                    >Payments</Link
                >.
            </p>
        </FormSection>
    </div>
</template>
