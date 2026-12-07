<script setup lang="ts">
import { Search } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

defineProps<{
    filters: { value: string; label: string }[];
    counts: Record<string, number>;
    filter: string;
    search: string;
    placeholder: string;
    isLoading: boolean;
}>();

defineEmits<{ filter: [value: string]; search: [value: string] }>();
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/30 p-3 sm:px-4"
    >
        <div class="flex flex-wrap gap-1" role="group" aria-label="Filter">
            <!-- One without anything in it is only in the way. -->
            <template v-for="item in filters" :key="item.value">
                <button
                    v-if="
                        !item.value ||
                        counts[item.value] ||
                        item.value === filter
                    "
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    :class="
                        item.value === filter
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    :aria-pressed="item.value === filter"
                    @click="$emit('filter', item.value)"
                >
                    {{ item.label }}
                    <span
                        class="rounded-full px-1.5 text-xs tabular-nums"
                        :class="
                            item.value === filter
                                ? 'bg-primary-foreground/20'
                                : 'bg-muted'
                        "
                        >{{ counts[item.value] ?? 0 }}</span
                    >
                </button>
            </template>
        </div>
        <div class="relative w-full sm:ml-auto sm:w-64">
            <Spinner
                v-if="isLoading"
                class="absolute top-2.5 left-3 size-4 text-muted-foreground"
            />
            <Search
                v-else
                class="absolute top-2.5 left-3 size-4 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                type="search"
                class="bg-card pl-9"
                :default-value="search"
                :placeholder="placeholder"
                :aria-label="placeholder"
                maxlength="100"
                @update:model-value="$emit('search', String($event))"
            />
        </div>
    </div>
</template>
