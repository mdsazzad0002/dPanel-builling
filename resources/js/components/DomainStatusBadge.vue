<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { DomainStatus } from '@/types/domain';

defineProps<{ status: DomainStatus }>();

const looks: Record<DomainStatus, { label: string; tone: Tone }> = {
    pending: { label: 'Being registered', tone: 'sky' },
    transferring: { label: 'Being transferred', tone: 'sky' },
    active: { label: 'Active', tone: 'green' },
    expired: { label: 'Expired', tone: 'red' },
    closed: { label: 'Closed', tone: 'gray' },
};
</script>

<template>
    <StatusPill :tone="looks[status].tone">{{
        looks[status].label
    }}</StatusPill>
</template>
