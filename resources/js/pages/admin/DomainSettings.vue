<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import FormSection from '@/components/admin/FormSection.vue';
import SettingCard from '@/components/admin/SettingCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    edit,
    registrar as saveRegistrar,
    test,
    update,
} from '@/routes/admin/domain-settings';

defineProps<{
    nameservers: string;
    registrars: {
        key: string;
        name: string;
        is_automatic: boolean;
        is_enabled: boolean;
        is_sandbox: boolean;
        fields: {
            name: string;
            label: string;
            type: 'text' | 'secret';
            value: string;
            is_set: boolean;
        }[];
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: edit() }] },
});
</script>

<template>
    <Head title="Domain settings" />

    <div class="space-y-6">
        <Form
            v-bind="update.form()"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Nameservers"
                description="New domains get these, unless the customer enters their own."
            >
                <div class="grid gap-2">
                    <Label for="nameservers">Your nameservers</Label>
                    <textarea
                        id="nameservers"
                        name="nameservers"
                        rows="4"
                        maxlength="2000"
                        class="w-full rounded-2xl border border-input bg-card px-3 py-2 font-mono text-sm shadow-sm outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                        :value="nameservers"
                        :placeholder="'ns1.example.com\nns2.example.com'"
                        autocapitalize="none"
                        autocomplete="off"
                        spellcheck="false"
                    ></textarea>
                    <p class="text-sm text-muted-foreground">
                        2 to 6, one on each line. When empty, customers must
                        enter their own.
                    </p>
                    <InputError :message="errors.nameservers" />
                </div>
                <div class="flex justify-end">
                    <Button type="submit" :disabled="processing">Save</Button>
                </div>
            </FormSection>
        </Form>
        <FormSection
            title="Registrars"
            description="Where domains are registered. You choose one for each ending under Domain prices."
        >
            <div class="space-y-3">
                <SettingCard
                    v-for="item in registrars"
                    :key="item.key"
                    :title="item.name"
                    :description="
                        item.is_automatic
                            ? 'Paid orders are registered by themselves.'
                            : 'Your staff register each paid order at any registrar, and mark it as done.'
                    "
                >
                    <template #status>
                        <StatusPill v-if="!item.is_enabled" tone="gray"
                            >Off</StatusPill
                        >
                        <StatusPill
                            v-else-if="item.is_automatic && item.is_sandbox"
                            tone="amber"
                            >Test mode</StatusPill
                        >
                        <StatusPill v-else tone="green">On</StatusPill>
                    </template>
                    <Form
                        v-bind="saveRegistrar.form(item.key)"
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
                            <Input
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
                                :autocomplete="
                                    field.type === 'secret'
                                        ? 'new-password'
                                        : 'off'
                                "
                            />
                            <InputError
                                :message="errors[`config.${field.name}`]"
                            />
                        </div>

                        <div class="space-y-3">
                            <label
                                v-if="item.is_automatic"
                                class="flex items-start gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    name="is_sandbox"
                                    value="1"
                                    class="mt-0.5 size-4 shrink-0 accent-primary"
                                    :checked="item.is_sandbox"
                                />
                                Test mode (sandbox): no real domains, but
                                customers still pay
                            </label>
                            <label class="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="is_enabled"
                                    value="1"
                                    class="mt-0.5 size-4 shrink-0 accent-primary"
                                    :checked="item.is_enabled"
                                />
                                Sell domains with it
                            </label>
                        </div>
                        <div class="flex justify-end">
                            <Button type="submit" :disabled="processing"
                                >Save</Button
                            >
                        </div>
                    </Form>
                    <Form
                        v-if="item.is_automatic"
                        v-bind="test.form(item.key)"
                        class="mt-5 border-t pt-4"
                        :options="{ preserveScroll: true }"
                        v-slot="{ errors, processing }"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <p class="text-sm text-muted-foreground">
                                Tests the saved details, so save changes first.
                            </p>
                            <Button
                                type="submit"
                                variant="outline"
                                :disabled="
                                    processing ||
                                    !item.fields.every((field) => field.is_set)
                                "
                            >
                                <Spinner v-if="processing" />
                                Test connection
                            </Button>
                        </div>
                        <InputError
                            class="mt-2 break-words"
                            role="alert"
                            :message="errors.test"
                        />
                    </Form>
                </SettingCard>
            </div>
        </FormSection>
    </div>
</template>
