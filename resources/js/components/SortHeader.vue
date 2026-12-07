<script setup lang="ts">
import { ArrowDown, ArrowUp, ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import type { ListQuery } from '@/composables/useListQuery';

const props = defineProps<{ column: string; list: ListQuery }>();

defineEmits<{ sort: [column: string] }>();

const direction = computed(() =>
    props.list.sort === props.column ? props.list.direction : null,
);
</script>

<template>
    <th
        class="p-3 font-medium"
        :aria-sort="
            direction === null
                ? 'none'
                : direction === 'asc'
                  ? 'ascending'
                  : 'descending'
        "
    >
        <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-sm uppercase outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            :class="{ 'text-foreground': direction }"
            @click="$emit('sort', column)"
        >
            <slot />
            <ArrowUp
                v-if="direction === 'asc'"
                class="size-3.5"
                aria-hidden="true"
            />
            <ArrowDown
                v-else-if="direction === 'desc'"
                class="size-3.5"
                aria-hidden="true"
            />
            <ChevronsUpDown
                v-else
                class="size-3.5 opacity-50"
                aria-hidden="true"
            />
        </button>
    </th>
</template>
