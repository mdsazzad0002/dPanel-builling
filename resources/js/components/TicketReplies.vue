<script setup lang="ts">
import { formatDateTime } from '@/lib/format';
import type { TicketReply } from '@/types/ticket';

defineProps<{ replies: TicketReply[] }>();
</script>

<template>
    <ol class="space-y-4">
        <li
            v-for="reply in replies"
            :key="reply.id"
            class="rounded-2xl border p-4 text-sm shadow-sm sm:p-5"
            :class="
                reply.is_staff ? 'border-primary/30 bg-primary/5' : 'bg-card'
            "
        >
            <p class="mb-2 flex flex-wrap justify-between gap-x-4 gap-y-1">
                <span class="font-medium wrap-anywhere"
                    >{{ reply.by
                    }}<span
                        v-if="reply.is_staff"
                        class="ml-2 text-xs font-normal text-muted-foreground"
                        >Support</span
                    ></span
                >
                <time
                    class="text-xs text-muted-foreground"
                    :datetime="reply.created_at"
                    >{{ formatDateTime(reply.created_at) }}</time
                >
            </p>
            <p class="wrap-anywhere whitespace-pre-line">{{ reply.message }}</p>
        </li>
    </ol>
</template>
