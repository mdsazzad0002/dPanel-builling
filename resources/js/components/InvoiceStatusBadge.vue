<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { InvoiceRow } from '@/types/billing';

const props = defineProps<{
    invoice: Pick<InvoiceRow, 'status' | 'due_at'>;
}>();

const isOverdue = computed(
    () =>
        props.invoice.status === 'unpaid' &&
        props.invoice.due_at !== null &&
        new Date(props.invoice.due_at) < new Date(),
);
</script>

<template>
    <Badge v-if="isOverdue" variant="destructive">Overdue</Badge>
    <Badge v-else-if="invoice.status === 'unpaid'" variant="secondary"
        >Unpaid</Badge
    >
    <Badge v-else-if="invoice.status === 'paid'">Paid</Badge>
    <Badge v-else variant="outline">Cancelled</Badge>
</template>
