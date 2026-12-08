<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormSection from '@/components/admin/FormSection.vue';
import SettingCard from '@/components/admin/SettingCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { countryName } from '@/lib/format';
import {
    destroy as removeTax,
    store as saveTax,
} from '@/routes/admin/tax-rates';
import { edit, gateway as saveGateway, update } from '@/routes/admin/billing';

const props = defineProps<{
    settings: {
        company_address: string | null;
        company_tax_number: string | null;
        invoice_prefix: string;
        invoice_due_days: string;
        tax_name: string | null;
        tax_rate: string;
    };
    /** For customers in these countries, instead of the one above. */
    tax_rates: { country: string; name: string | null; rate: string }[];
    countries: string[];
    gateways: {
        key: string;
        name: string;
        is_online: boolean;
        is_enabled: boolean;
        is_sandbox: boolean;
        currencies: string[];
        all_currencies: string[];
        webhook_url: string | null;
        fields: {
            name: string;
            label: string;
            type: 'text' | 'secret' | 'textarea';
            value: string;
            is_set: boolean;
        }[];
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: edit() }] },
});

const sortedCountries = computed(() =>
    props.countries
        .map((code) => ({ code, name: countryName(code) }))
        .sort((a, b) => a.name.localeCompare(b.name)),
);

const area =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head title="Payment settings" />

    <div class="space-y-6">
        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Invoices"
                description="Changes count for new invoices; old ones stay as they are."
            >
                <div class="grid gap-2">
                    <Label for="company_address">Your address</Label>
                    <textarea
                        id="company_address"
                        name="company_address"
                        rows="3"
                        maxlength="500"
                        :class="area"
                        :value="settings.company_address ?? ''"
                    ></textarea>
                    <InputError :message="errors.company_address" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="company_tax_number"
                            >Your tax number (optional)</Label
                        >
                        <Input
                            id="company_tax_number"
                            name="company_tax_number"
                            :default-value="
                                settings.company_tax_number ?? undefined
                            "
                        />
                        <InputError :message="errors.company_tax_number" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="invoice_prefix"
                            >Invoice numbers start with</Label
                        >
                        <Input
                            id="invoice_prefix"
                            name="invoice_prefix"
                            required
                            :default-value="settings.invoice_prefix"
                        />
                        <InputError :message="errors.invoice_prefix" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="invoice_due_days">Days to pay</Label>
                        <Input
                            id="invoice_due_days"
                            name="invoice_due_days"
                            type="number"
                            min="1"
                            max="90"
                            required
                            :default-value="settings.invoice_due_days"
                        />
                        <InputError :message="errors.invoice_due_days" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="tax_name">Name of the tax (optional)</Label>
                        <Input
                            id="tax_name"
                            name="tax_name"
                            placeholder="VAT"
                            :default-value="settings.tax_name ?? undefined"
                        />
                        <InputError :message="errors.tax_name" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="tax_rate">Tax in percent</Label>
                        <Input
                            id="tax_rate"
                            name="tax_rate"
                            inputmode="decimal"
                            required
                            :default-value="settings.tax_rate"
                        />
                        <p class="text-sm text-muted-foreground">
                            Added to the prices. 0 is no tax. A country can have
                            its own tax, below.
                        </p>
                        <InputError :message="errors.tax_rate" />
                    </div>
                </div>
                <div class="flex justify-end">
                    <Button type="submit" :disabled="processing">Save</Button>
                </div>
            </FormSection>
        </Form>
        <FormSection
            title="Tax by country"
            description="For customers with a billing address there. All others pay the tax above. Ask your accountant what you have to charge."
        >
            <ul v-if="tax_rates.length" class="divide-y rounded-xl border">
                <li
                    v-for="tax in tax_rates"
                    :key="tax.country"
                    class="flex items-center justify-between gap-4 px-4 py-2 text-sm"
                >
                    <span
                        >{{ countryName(tax.country) }}:
                        {{ tax.name ?? settings.tax_name ?? 'Tax' }}
                        {{ Number(tax.rate) }}%</span
                    >
                    <Form
                        v-bind="removeTax.form(tax.country)"
                        :options="{ preserveScroll: true }"
                        v-slot="{ processing }"
                        ><Button
                            type="submit"
                            size="sm"
                            variant="ghost"
                            :disabled="processing"
                            :aria-label="`Remove the tax of ${countryName(tax.country)}`"
                            >Remove</Button
                        ></Form
                    >
                </li>
            </ul>
            <Form
                v-bind="saveTax.form()"
                class="grid items-start gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                reset-on-success
                :options="{ preserveScroll: true }"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="tax-country">Country</Label>
                    <select
                        id="tax-country"
                        name="country"
                        required
                        :class="area"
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
                <div class="grid gap-2">
                    <Label for="tax-name">Name (optional)</Label>
                    <Input id="tax-name" name="name" maxlength="30" />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="tax-percent">Percent</Label>
                    <Input
                        id="tax-percent"
                        name="rate"
                        required
                        inputmode="decimal"
                    />
                    <InputError :message="errors.rate" />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    class="sm:mt-5.5"
                    :disabled="processing"
                    >Save</Button
                >
            </Form>
        </FormSection>
        <FormSection
            title="Ways to pay"
            description="Customers see the ones that take the currency of their invoice."
        >
            <div class="space-y-3">
                <SettingCard
                    v-for="item in gateways"
                    :key="item.key"
                    :title="item.name"
                    :description="
                        item.currencies.length
                            ? `Takes ${item.currencies.join(', ')}`
                            : 'Takes no currency yet'
                    "
                >
                    <template #status>
                        <StatusPill v-if="!item.is_enabled" tone="gray"
                            >Off</StatusPill
                        >
                        <StatusPill
                            v-else-if="item.is_online && item.is_sandbox"
                            tone="amber"
                            >Test mode</StatusPill
                        >
                        <StatusPill v-else tone="green">On</StatusPill>
                    </template>
                    <Form
                        v-bind="saveGateway.form(item.key)"
                        class="space-y-5"
                        :options="{ preserveScroll: true }"
                        v-slot="{ errors, processing }"
                    >
                        <div
                            v-for="field in item.fields"
                            :key="field.name"
                            class="grid gap-2"
                        >
                            <Label :for="`${item.key}-${field.name}`">{{
                                field.label
                            }}</Label>
                            <textarea
                                v-if="field.type === 'textarea'"
                                :id="`${item.key}-${field.name}`"
                                :name="`config[${field.name}]`"
                                rows="4"
                                maxlength="2000"
                                :class="area"
                                :value="field.value"
                            ></textarea>
                            <Input
                                v-else
                                :id="`${item.key}-${field.name}`"
                                :name="`config[${field.name}]`"
                                :type="
                                    field.type === 'secret'
                                        ? 'password'
                                        : 'text'
                                "
                                :default-value="field.value"
                                :placeholder="
                                    field.type === 'secret' && field.is_set
                                        ? 'Saved. Leave empty to keep it.'
                                        : undefined
                                "
                                autocomplete="off"
                            />
                            <InputError
                                :message="errors[`config.${field.name}`]"
                            />
                        </div>

                        <fieldset class="flex flex-wrap gap-4 text-sm">
                            <legend class="mb-2 font-medium">
                                Currencies it takes
                            </legend>
                            <p
                                v-if="!item.all_currencies.length"
                                class="text-destructive"
                            >
                                It cannot take any currency of your shop.
                            </p>
                            <label
                                v-for="currency in item.all_currencies"
                                :key="currency"
                                class="flex items-center gap-2"
                            >
                                <input
                                    type="checkbox"
                                    name="currencies[]"
                                    :value="currency"
                                    class="size-4 accent-primary"
                                    :checked="
                                        item.currencies.includes(currency)
                                    "
                                />
                                {{ currency }}
                            </label>
                        </fieldset>
                        <InputError :message="errors.currencies" />

                        <p
                            v-if="item.webhook_url"
                            class="text-sm break-all text-muted-foreground"
                        >
                            Webhook (IPN) address to enter at the gateway:
                            <code>{{ item.webhook_url }}</code>
                        </p>

                        <label
                            v-if="item.is_online"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                name="is_sandbox"
                                value="1"
                                class="size-4 accent-primary"
                                :checked="item.is_sandbox"
                            />
                            Test mode (sandbox): no real money, but invoices
                            count as paid
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="is_enabled"
                                value="1"
                                class="size-4 accent-primary"
                                :checked="item.is_enabled"
                            />
                            Customers can use it
                        </label>
                        <div class="flex justify-end">
                            <Button type="submit" :disabled="processing"
                                >Save</Button
                            >
                        </div>
                    </Form>
                </SettingCard>
            </div>
        </FormSection>
    </div>
</template>
