<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { TransferStatus } from '@/types/transfer';

defineProps<{ status: TransferStatus }>();

const looks: Record<TransferStatus, { label: string; tone: Tone }> = {
    running: { label: 'Copying', tone: 'sky' },
    failed: { label: 'Stopped', tone: 'red' },
    review: { label: 'To confirm', tone: 'amber' },
    completed: { label: 'Moved', tone: 'green' },
    cancelled: { label: 'Cancelled', tone: 'gray' },
};
</script>

<template>
    <StatusPill :tone="looks[status].tone">{{
        looks[status].label
    }}</StatusPill>
</template>
