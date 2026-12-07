<script setup lang="ts">
export type Tone = 'green' | 'amber' | 'red' | 'sky' | 'gray';

/** The one look for a status, everywhere. */
defineProps<{ tone: Tone }>();

const tones: Record<Tone, string> = {
    green: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    amber: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    red: 'bg-red-500/10 text-red-700 dark:text-red-300',
    sky: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    gray: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <span
        class="inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-current/20 ring-inset"
        :class="tones[tone]"
    >
        <span
            class="size-1.5 rounded-full bg-current"
            aria-hidden="true"
        ></span>
        <slot />
    </span>
</template>
