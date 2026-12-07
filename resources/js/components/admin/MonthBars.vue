<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatMoney } from '@/lib/format';

/** Twelve bars for one currency. The table next to it has the same numbers. */
const props = defineProps<{ months: number[]; currency: string }>();

const names = Array.from({ length: 12 }, (_, month) =>
    new Date(2024, month, 1).toLocaleDateString('en', { month: 'short' }),
);
const active = ref<number | null>(null);

// More went back than came in: below the line.
const top = computed(() => Math.max(0, ...props.months));
const bottom = computed(() => Math.min(0, ...props.months));
const range = computed(() => top.value - bottom.value || 1);
const bars = computed(() =>
    props.months.map((amount) => ({
        amount,
        height: `${(Math.abs(amount) / range.value) * 100}%`,
        offset: `${((top.value - Math.max(0, amount)) / range.value) * 100}%`,
    })),
);
</script>

<template>
    <div aria-hidden="true" @mouseleave="active = null">
        <p class="h-6 text-sm tabular-nums">
            <template v-if="active !== null"
                ><span class="text-muted-foreground">{{ names[active] }}</span>
                <strong class="ml-2">{{
                    formatMoney(months[active], currency)
                }}</strong></template
            >
        </p>
        <div class="relative flex h-40">
            <div
                class="absolute inset-x-0 h-px bg-border"
                :style="{ top: `${(top / range) * 100}%` }"
            ></div>
            <div
                v-for="(bar, month) in bars"
                :key="month"
                class="relative flex-1 rounded-sm"
                :class="{ 'bg-muted/60': active === month }"
                @mouseenter="active = month"
            >
                <div
                    class="absolute left-1/2 w-3/5 max-w-6 -translate-x-1/2 bg-primary"
                    :class="bar.amount < 0 ? 'rounded-b' : 'rounded-t'"
                    :style="{ top: bar.offset, height: bar.height }"
                ></div>
            </div>
        </div>
        <div class="mt-1 flex text-xs text-muted-foreground">
            <span
                v-for="name in names"
                :key="name"
                class="flex-1 text-center"
                >{{ name }}</span
            >
        </div>
    </div>
</template>
