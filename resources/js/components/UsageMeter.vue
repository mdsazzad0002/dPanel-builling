<script setup lang="ts">
import { computed } from 'vue';
import { formatStorage } from '@/lib/format';
import type { UsageRow } from '@/types/usage';

const props = defineProps<{ row: UsageRow }>();

const amount = (value: number) =>
    props.row.unit === 'MB'
        ? formatStorage(value)
        : `${value}${props.row.unit}`;
const text = computed(() => {
    const { used, limit } = props.row;

    if (used === null) {
        return 'Not measured yet';
    }

    return limit === null
        ? amount(used)
        : `${amount(used)} of ${amount(limit)}`;
});
const color = computed(() =>
    (props.row.percent ?? 0) >= 100
        ? 'bg-red-600'
        : (props.row.percent ?? 0) >= 80
          ? 'bg-amber-500'
          : 'bg-emerald-600',
);
</script>

<template>
    <div>
        <div class="flex justify-between gap-3 text-sm">
            <span class="text-muted-foreground">{{ row.label }}</span>
            <span class="text-right tabular-nums">{{ text }}</span>
        </div>
        <div
            v-if="row.percent !== null"
            class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-label="row.label"
            :aria-valuenow="Math.min(row.percent, 100)"
            aria-valuemin="0"
            aria-valuemax="100"
        >
            <div
                class="h-full rounded-full"
                :class="color"
                :style="{ width: `${Math.min(row.percent, 100)}%` }"
            />
        </div>
    </div>
</template>
