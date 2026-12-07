<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import type { NavItem } from '@/types';

const props = defineProps<{
    label: string;
    count: number;
    icon: LucideIcon;
    href: NavItem['href'];
    tone: 'sky' | 'emerald' | 'red' | 'amber' | 'violet' | 'slate';
}>();

const tones = {
    sky: ['bg-sky-600', 'text-sky-700 dark:text-sky-300'],
    emerald: ['bg-emerald-600', 'text-emerald-700 dark:text-emerald-300'],
    red: ['bg-red-600', 'text-red-700 dark:text-red-300'],
    amber: ['bg-amber-500', 'text-amber-800 dark:text-amber-300'],
    violet: ['bg-violet-600', 'text-violet-700 dark:text-violet-300'],
    slate: ['bg-slate-500', 'text-slate-600 dark:text-slate-300'],
};
</script>

<template>
    <Link
        :href="href"
        class="group relative flex h-full items-start justify-between gap-2 overflow-hidden rounded-2xl border bg-card p-4 pb-5 shadow-sm transition duration-200 outline-none hover:-translate-y-0.5 hover:shadow-md focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:p-5 sm:pb-6"
    >
        <span>
            <span
                class="block text-3xl font-bold tracking-tight tabular-nums sm:text-4xl"
                :class="{ 'text-muted-foreground': !count }"
                >{{ count }}</span
            >
            <span class="mt-1 block text-sm text-muted-foreground">{{
                label
            }}</span>
        </span>
        <component
            :is="icon"
            class="size-7 shrink-0 opacity-70 transition group-hover:scale-110 group-hover:opacity-100 sm:size-8"
            :class="count ? tones[props.tone][1] : 'text-muted-foreground'"
            aria-hidden="true"
        />
        <span
            class="absolute inset-x-0 bottom-0 h-1"
            :class="count ? tones[props.tone][0] : 'bg-border'"
            aria-hidden="true"
        />
    </Link>
</template>
