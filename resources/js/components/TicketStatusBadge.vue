<script setup lang="ts">
import { computed } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { TicketStatus } from '@/types/ticket';

const props = defineProps<{ status: TicketStatus; forCustomer?: boolean }>();

const look = computed<{ label: string; tone: Tone }>(() => {
    switch (props.status) {
        case 'open':
            return props.forCustomer
                ? { label: 'Waiting for us', tone: 'sky' }
                : { label: 'Needs an answer', tone: 'amber' };
        case 'answered':
            return { label: 'Answered', tone: 'green' };
        default:
            return { label: 'Closed', tone: 'gray' };
    }
});
</script>

<template>
    <StatusPill :tone="look.tone">{{ look.label }}</StatusPill>
</template>
