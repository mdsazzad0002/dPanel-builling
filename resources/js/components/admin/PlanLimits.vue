<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatStorage } from '@/lib/format';

/** The limits of a plan that billing manages on its dPanel servers. */
const props = defineProps<{
    limits: Record<string, number | boolean> | null;
    errors: Record<string, string>;
}>();

type Field = { name: string; label: string; start: number; min?: number };
const main: Field[] = [
    { name: 'websites', label: 'Websites', start: 1 },
    { name: 'databases', label: 'Databases', start: 1 },
    { name: 'mailboxes', label: 'Mailboxes', start: 5, min: 1 },
    {
        name: 'bandwidth_gb',
        label: 'Bandwidth a month (GB), 0 is unlimited',
        start: 100,
    },
];
const more: Field[] = [
    { name: 'cpu_percent', label: 'CPU (%), 100 is one core', start: 0 },
    { name: 'memory_mb', label: 'Memory (MB)', start: 0 },
    { name: 'processes', label: 'Processes', start: 0 },
    { name: 'emails_per_hour', label: 'Emails an hour', start: 0 },
    { name: 'emails_per_day', label: 'Emails a day', start: 0 },
];
const value = (name: string, start: number) =>
    Number(props.limits?.[name] ?? start);
const storage = ref(value('storage_mb', 5120));
const moreIsOpen =
    more.some((field) => value(field.name, 0) > 0) ||
    Boolean(props.limits?.enforce_storage || props.limits?.block_bandwidth);
</script>

<template>
    <div class="space-y-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="grid content-start gap-2">
                <Label for="storage_mb"
                    >Storage (MB)
                    <span
                        v-if="storage >= 1024"
                        class="font-normal text-muted-foreground"
                        >{{ formatStorage(storage) }}</span
                    ></Label
                >
                <Input
                    id="storage_mb"
                    v-model.number="storage"
                    name="limits[storage_mb]"
                    type="number"
                    min="1"
                    required
                />
                <InputError :message="errors['limits.storage_mb']" />
            </div>
            <div
                v-for="field in main"
                :key="field.name"
                class="grid content-start gap-2"
            >
                <Label :for="field.name">{{ field.label }}</Label>
                <Input
                    :id="field.name"
                    :name="`limits[${field.name}]`"
                    type="number"
                    :min="field.min ?? 0"
                    :default-value="value(field.name, field.start)"
                    required
                />
                <InputError :message="errors[`limits.${field.name}`]" />
            </div>
        </div>
        <details :open="moreIsOpen" class="rounded-lg border p-4">
            <summary class="cursor-pointer text-sm font-medium">
                More limits
            </summary>
            <p class="mt-2 text-sm text-muted-foreground">
                0 is no limit. The store does not show these.
            </p>
            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                <div
                    v-for="field in more"
                    :key="field.name"
                    class="grid content-start gap-2"
                >
                    <Label :for="field.name">{{ field.label }}</Label>
                    <Input
                        :id="field.name"
                        :name="`limits[${field.name}]`"
                        type="number"
                        min="0"
                        :default-value="value(field.name, field.start)"
                        required
                    />
                    <InputError :message="errors[`limits.${field.name}`]" />
                </div>
            </div>
            <div class="mt-5 space-y-3 text-sm">
                <label class="flex items-start gap-2">
                    <input
                        type="checkbox"
                        name="limits[enforce_storage]"
                        value="1"
                        :checked="Boolean(limits?.enforce_storage)"
                        class="mt-0.5 size-4 accent-primary"
                    />
                    When the storage is full, stop new files. Otherwise dPanel
                    only tells.
                </label>
                <label class="flex items-start gap-2">
                    <input
                        type="checkbox"
                        name="limits[block_bandwidth]"
                        value="1"
                        :checked="Boolean(limits?.block_bandwidth)"
                        class="mt-0.5 size-4 accent-primary"
                    />
                    When the bandwidth is used up, close the websites until the
                    month ends.
                </label>
            </div>
        </details>
    </div>
</template>
