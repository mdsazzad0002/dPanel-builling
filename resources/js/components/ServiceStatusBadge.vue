<script setup lang="ts">
import { computed } from 'vue';
import type { ServiceStatus } from '@/types/service';

const props = defineProps<{
    status: ServiceStatus;
    /** Customers need not know that the staff have something to fix. */
    forCustomer?: boolean;
}>();

const looks: Record<ServiceStatus, { label: string; tone: string }> = {
    pending: {
        label: 'Being set up',
        tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    },
    failed: {
        label: 'Failed',
        tone: 'bg-red-500/10 text-red-700 dark:text-red-300',
    },
    active: {
        label: 'Active',
        tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    suspended: {
        label: 'Suspended',
        tone: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    },
    terminated: {
        label: 'Closed',
        tone: 'bg-muted text-muted-foreground',
    },
};

const look = computed(
    () =>
        looks[
            props.forCustomer && props.status === 'failed'
                ? 'pending'
                : props.status
        ],
);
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
