<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { ref } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

/** One of several things with their own settings; closed, it shows how it is set. */
defineProps<{ title: string; description?: string }>();

const isOpen = ref(false);
</script>

<template>
    <Collapsible v-model:open="isOpen" class="rounded-xl border">
        <CollapsibleTrigger
            class="flex w-full items-center gap-3 rounded-xl p-4 text-left transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <span class="min-w-0 flex-1">
                <span class="block font-medium">{{ title }}</span>
                <span
                    v-if="description"
                    class="mt-0.5 block text-sm text-muted-foreground"
                    >{{ description }}</span
                >
            </span>
            <slot name="status" />
            <ChevronDown
                class="size-4 shrink-0 text-muted-foreground transition-transform"
                :class="{ 'rotate-180': isOpen }"
                aria-hidden="true"
            />
        </CollapsibleTrigger>
        <CollapsibleContent>
            <div class="border-t p-4 sm:p-5"><slot /></div>
        </CollapsibleContent>
    </Collapsible>
</template>
