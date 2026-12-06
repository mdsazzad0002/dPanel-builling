<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import SettingController from '@/actions/App/Http/Controllers/Admin/SettingController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/admin/settings';

const props = defineProps<{
    settings: {
        company_name: string;
        tagline: string | null;
        alert_email: string | null;
        support_email: string | null;
        support_phone: string | null;
        default_currency: string;
        primary_color: string | null;
    };
    currencies: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'System settings', href: edit() }] },
});

const page = usePage();
const color = ref(props.settings.primary_color ?? '');
</script>

<template>
    <Head title="System settings" />

    <div class="max-w-2xl px-4 py-6">
        <Heading
            title="System settings"
            description="Your company, your brand and where alerts go"
        />

        <Form
            v-bind="SettingController.update.form()"
            class="space-y-6"
            :reset-on-success="['logo', 'remove_logo']"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="company_name">Company name</Label>
                <Input
                    id="company_name"
                    name="company_name"
                    :default-value="settings.company_name"
                    required
                />
                <InputError :message="errors.company_name" />
            </div>

            <div class="grid gap-2">
                <Label for="tagline">Headline of the store</Label>
                <Input
                    id="tagline"
                    name="tagline"
                    :default-value="settings.tagline ?? undefined"
                    placeholder="Hosting plans"
                    maxlength="200"
                />
                <InputError :message="errors.tagline" />
            </div>

            <div class="grid gap-2">
                <Label for="logo">Logo</Label>
                <img
                    v-if="page.props.brand.logo"
                    :src="page.props.brand.logo"
                    alt="Current logo"
                    class="h-16 w-fit max-w-full rounded-md border object-contain p-2"
                />
                <Input
                    id="logo"
                    name="logo"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                />
                <p class="text-sm text-muted-foreground">
                    PNG, JPG or WebP, at most 1 MB. A square one fits best.
                </p>
                <label
                    v-if="page.props.brand.logo"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        type="checkbox"
                        name="remove_logo"
                        value="1"
                        class="size-4 accent-primary"
                    />
                    Remove the current logo
                </label>
                <InputError :message="errors.logo" />
            </div>

            <div class="grid gap-2">
                <Label for="primary_color">Brand colour</Label>
                <div class="flex items-center gap-2">
                    <input
                        type="color"
                        aria-label="Pick a brand colour"
                        class="h-9 w-12 rounded-md border"
                        :value="color || '#171717'"
                        @input="
                            color = ($event.target as HTMLInputElement).value
                        "
                    />
                    <Input
                        id="primary_color"
                        v-model="color"
                        name="primary_color"
                        class="w-32"
                        placeholder="Default"
                    />
                    <Button
                        v-if="color"
                        type="button"
                        variant="ghost"
                        @click="color = ''"
                        >Use the default</Button
                    >
                </div>
                <InputError :message="errors.primary_color" />
            </div>

            <div class="grid gap-2">
                <Label for="default_currency">Default currency</Label>
                <select
                    id="default_currency"
                    name="default_currency"
                    class="w-32 rounded-2xl border border-input bg-card px-3 py-2 text-sm shadow-sm dark:bg-input/30"
                    :value="settings.default_currency"
                >
                    <option
                        v-for="currency in currencies"
                        :key="currency"
                        :value="currency"
                    >
                        {{ currency }}
                    </option>
                </select>
                <InputError :message="errors.default_currency" />
            </div>

            <div class="grid gap-2">
                <Label for="alert_email">Server alerts go to</Label>
                <Input
                    id="alert_email"
                    name="alert_email"
                    type="email"
                    :default-value="settings.alert_email ?? undefined"
                    placeholder="Every administrator"
                />
                <InputError :message="errors.alert_email" />
            </div>

            <div class="grid gap-2">
                <Label for="support_email">Support email (optional)</Label>
                <Input
                    id="support_email"
                    name="support_email"
                    type="email"
                    :default-value="settings.support_email ?? undefined"
                    maxlength="255"
                />
                <InputError :message="errors.support_email" />
            </div>

            <div class="grid gap-2">
                <Label for="support_phone">Support phone (optional)</Label>
                <Input
                    id="support_phone"
                    name="support_phone"
                    type="tel"
                    :default-value="settings.support_phone ?? undefined"
                    maxlength="30"
                />
                <p class="text-sm text-muted-foreground">
                    Both show at the top and bottom of the store.
                </p>
                <InputError :message="errors.support_phone" />
            </div>

            <Button type="submit" :disabled="processing">Save</Button>
        </Form>
    </div>
</template>
