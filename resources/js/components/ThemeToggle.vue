<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

const { updateAppearance } = useAppearance();

// Read the <html> class, so "system" shows what is really on screen.
const isDark = ref(false);

onMounted(() => {
    isDark.value = document.documentElement.classList.contains('dark');
});

function toggle(): void {
    isDark.value = !isDark.value;
    updateAppearance(isDark.value ? 'dark' : 'light');
}
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        class="h-9 w-9 cursor-pointer"
        :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        @click="toggle"
    >
        <Sun v-if="isDark" class="size-5" />
        <Moon v-else class="size-5" />
        <span class="sr-only">{{
            isDark ? 'Switch to light mode' : 'Switch to dark mode'
        }}</span>
    </Button>
</template>
