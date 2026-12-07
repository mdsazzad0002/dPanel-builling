<script setup lang="ts">
/** The top of a page about one thing. */
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1
                    class="text-2xl font-bold tracking-tight wrap-anywhere sm:text-[1.75rem]"
                >
                    {{ title }}
                </h1>
                <slot name="status" />
            </div>
            <p
                v-if="description"
                class="text-sm wrap-anywhere text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2"><slot /></div>
    </header>
</template>
