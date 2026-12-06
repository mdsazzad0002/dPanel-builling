<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md"
        :class="{
            'bg-primary text-primary-foreground': !page.props.brand.logo,
        }"
    >
        <AppLogoIcon :class="page.props.brand.logo ? 'size-8' : 'size-5'" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            page.props.name
        }}</span>
    </div>
</template>
