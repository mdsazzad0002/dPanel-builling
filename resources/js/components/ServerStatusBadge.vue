<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { ServerStatus } from '@/types/server';

defineProps<{ status: ServerStatus }>();

const looks: Record<ServerStatus, { label: string; tone: Tone }> = {
    unknown: { label: 'Not checked', tone: 'gray' },
    up: { label: 'Up', tone: 'green' },
    degraded: { label: 'Needs attention', tone: 'amber' },
    down: { label: 'Down', tone: 'red' },
};
</script>

<template>
    <StatusPill :tone="looks[status].tone">{{
        looks[status].label
    }}</StatusPill>
</template>
