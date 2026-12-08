<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { countryName } from '@/lib/format';

const props = defineProps<{
    profile: Record<string, string | null> | null;
    countries: string[];
    errors: Record<string, string | undefined>;
}>();

const emit = defineEmits<{ country: [code: string] }>();

const sortedCountries = computed(() =>
    props.countries
        .map((code) => ({ code, name: countryName(code) }))
        .sort((a, b) => a.name.localeCompare(b.name)),
);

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
                :default-value="profile?.[field.name] ?? undefined"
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
                @change="
                    emit('country', ($event.target as HTMLSelectElement).value)
                "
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
</template>
