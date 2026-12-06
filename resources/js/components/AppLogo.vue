<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-lg"
        :class="{
            'bg-gradient-to-br from-primary to-primary/70 text-primary-foreground shadow-md ring-1 ring-white/15 ring-inset':
                !page.props.brand.logo,
        }"
    >
        <AppLogoIcon :class="page.props.brand.logo ? 'size-8' : 'size-5'" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span
            class="mb-0.5 truncate text-[0.9375rem] leading-tight font-bold tracking-tight"
            >{{ page.props.name }}</span
        >
    </div>
</template>
