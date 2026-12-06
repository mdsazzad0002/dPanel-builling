<script setup lang="ts">
import { computed } from 'vue';
import type { DomainStatus } from '@/types/domain';

const props = defineProps<{ status: DomainStatus }>();

const looks: Record<DomainStatus, { label: string; tone: string }> = {
    pending: {
        label: 'Being registered',
        tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    },
    transferring: {
        label: 'Being transferred',
        tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    },
    active: {
        label: 'Active',
        tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    expired: {
        label: 'Expired',
        tone: 'bg-red-500/10 text-red-700 dark:text-red-300',
    },
    closed: {
        label: 'Closed',
        tone: 'bg-muted text-muted-foreground',
    },
};

const look = computed(() => looks[props.status]);
</script>

<template>
    <span
        class="inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-current/20 ring-inset"
        :class="look.tone"
    >
        <span
            class="size-1.5 rounded-full bg-current"
            aria-hidden="true"
        ></span>
        {{ look.label }}
    </span>
</template>
