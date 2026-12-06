<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { ServerStatus } from '@/types/server';

defineProps<{ status: ServerStatus }>();

const labels: Record<ServerStatus, string> = {
    unknown: 'Not checked',
    up: 'Up',
    degraded: 'Needs attention',
    down: 'Down',
};

const colours: Record<ServerStatus, string> = {
    unknown: 'text-muted-foreground',
    up: 'border-green-600/30 bg-green-600/10 text-green-700 dark:text-green-400',
    degraded:
        'border-amber-600/30 bg-amber-600/10 text-amber-700 dark:text-amber-400',
    down: 'border-red-600/30 bg-red-600/10 text-red-700 dark:text-red-400',
};
</script>

<template>
    <Badge variant="outline" :class="colours[status]">{{
        labels[status]
    }}</Badge>
</template>
