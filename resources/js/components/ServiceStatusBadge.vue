<script setup lang="ts">
import { computed } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { ServiceStatus } from '@/types/service';

const props = defineProps<{
    status: ServiceStatus;
    /** Customers need not know that the staff have something to fix. */
    forCustomer?: boolean;
}>();

const looks: Record<ServiceStatus, { label: string; tone: Tone }> = {
    pending: { label: 'Being set up', tone: 'sky' },
    failed: { label: 'Failed', tone: 'red' },
    active: { label: 'Active', tone: 'green' },
    suspended: { label: 'Suspended', tone: 'amber' },
    terminated: { label: 'Closed', tone: 'gray' },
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
    <StatusPill :tone="look.tone">{{ look.label }}</StatusPill>
</template>
