<script setup lang="ts">
/** One part of a form: what it is on the left, the fields on the right. */
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <section
        class="grid gap-x-10 gap-y-5 rounded-2xl border bg-card p-5 shadow-sm sm:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2.2fr)]"
    >
        <div>
            <h2 class="font-semibold">{{ title }}</h2>
            <p v-if="description" class="mt-1 text-sm text-muted-foreground">
                {{ description }}
            </p>
            <slot name="intro" />
        </div>
        <div class="flex min-w-0 flex-col gap-5"><slot /></div>
    </section>
</template>
