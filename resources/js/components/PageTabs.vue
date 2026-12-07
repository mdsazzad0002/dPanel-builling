<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, ref } from 'vue';

/** Each tab has a slot with its key. */
const props = defineProps<{
    tabs: { key: string; label: string }[];
    label: string;
}>();

// ?tab=upgrade, from a menu in a list.
const wanted = ref(
    new URLSearchParams(usePage().url.split('?')[1] ?? '').get('tab') ?? '',
);
const tab = computed({
    get: () =>
        props.tabs.some((item) => item.key === wanted.value)
            ? wanted.value
            : props.tabs[0].key,
    set: (value: string) => (wanted.value = value),
});
</script>

<template>
    <TabsRoot v-model="tab">
        <TabsList
            v-if="tabs.length > 1"
            class="mb-6 flex gap-1 overflow-x-auto border-b"
            :aria-label="label"
        >
            <TabsTrigger
                v-for="item in tabs"
                :key="item.key"
                :value="item.key"
                class="border-b-2 border-transparent px-4 py-2.5 text-sm font-medium whitespace-nowrap text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset data-[state=active]:border-primary data-[state=active]:text-foreground"
                >{{ item.label }}</TabsTrigger
            >
        </TabsList>
        <TabsContent
            v-for="item in tabs"
            :key="item.key"
            :value="item.key"
            class="space-y-6 outline-none"
        >
            <slot :name="item.key" />
        </TabsContent>
    </TabsRoot>
</template>
