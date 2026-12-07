<script setup lang="ts">
import { ref, watch } from 'vue';
import { Input } from '@/components/ui/input';

/** One rate, to type in the direction that is easiest. The first one is sent. */
const props = defineProps<{ code: string; main: string; rate?: string }>();

const number = /^\d+(\.\d+)?$/;

function inverse(value: string, digits: number): string {
    if (!number.test(value) || Number(value) === 0) {
        return '';
    }

    const result = Number((1 / Number(value)).toPrecision(digits)).toFixed(12);

    return result.replace(/\.?0+$/, '');
}

const rate = ref(props.rate ?? '');
const reverse = ref(inverse(rate.value, 8));
watch(
    () => props.rate,
    (value) => {
        rate.value = value ?? '';
        reverse.value = inverse(rate.value, 8);
    },
);
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2">
        <label class="flex items-center gap-2 text-sm whitespace-nowrap">
            1 {{ code }} =
            <Input
                name="rate"
                :model-value="rate"
                class="min-w-0 tabular-nums"
                inputmode="decimal"
                autocomplete="off"
                required
                @update:model-value="
                    (value) => {
                        rate = String(value);
                        reverse = inverse(rate, 8);
                    }
                "
            />
            {{ main }}
        </label>
        <label class="flex items-center gap-2 text-sm whitespace-nowrap">
            1 {{ main }} =
            <Input
                :model-value="reverse"
                class="min-w-0 tabular-nums"
                inputmode="decimal"
                autocomplete="off"
                @update:model-value="
                    (value) => {
                        reverse = String(value);
                        rate = inverse(reverse, 12);
                    }
                "
            />
            {{ code }}
        </label>
    </div>
</template>
