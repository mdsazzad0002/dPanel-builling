<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ inheritAttrs: false });

const page = usePage();
const logo = computed(() => page.props.brand.logo);
</script>

<template>
    <img
        v-if="logo"
        :src="logo"
        :alt="page.props.name"
        v-bind="$attrs"
        class="object-contain"
    />
    <svg
        v-else
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        aria-hidden="true"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            fill-rule="evenodd"
            d="M4 3h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm2 3v2h2V6H6Zm-2 7h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2Zm2 3v2h2v-2H6Z"
        />
    </svg>
</template>
