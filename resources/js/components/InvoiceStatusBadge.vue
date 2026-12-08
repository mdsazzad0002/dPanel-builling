<script setup lang="ts">
import { computed } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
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
    <StatusPill v-if="isOverdue" tone="red">Overdue</StatusPill>
    <StatusPill v-else-if="invoice.status === 'unpaid'" tone="amber"
        >Unpaid</StatusPill
    >
    <StatusPill v-else-if="invoice.status === 'paid'" tone="green"
        >Paid</StatusPill
    >
    <StatusPill v-else-if="invoice.status === 'refunded'" tone="sky"
        >Refunded</StatusPill
    >
    <StatusPill v-else tone="gray">Cancelled</StatusPill>
</template>
