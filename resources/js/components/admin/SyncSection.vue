<script setup lang="ts">
/** A list on the sync page: what it is, and one row for each thing on the panel. */
defineProps<{
    title: string;
    description: string;
    empty: string;
    count: number;
}>();
</script>

<template>
    <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
        <div class="border-b bg-muted/30 px-4 py-3">
            <h2 class="font-medium">{{ title }}</h2>
            <p class="text-sm text-muted-foreground">{{ description }}</p>
        </div>
        <p v-if="!count" class="p-6 text-center text-sm text-muted-foreground">
            {{ empty }}
        </p>
        <ul v-else class="divide-y text-sm">
            <slot />
        </ul>
    </section>
</template>
