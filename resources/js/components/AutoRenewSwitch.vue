<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { autoRenew } from '@/routes/domains';
import type { DomainRow } from '@/types/domain';

const props = defineProps<{ domain: DomainRow }>();

const switching = ref(false);

function toggle(): void {
    router.put(
        autoRenew(props.domain.id),
        { auto_renew: !props.domain.auto_renew, stay: true },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (switching.value = true),
            onFinish: () => (switching.value = false),
        },
    );
}
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="domain.auto_renew"
        :aria-label="`Automatic renewal of ${domain.name}`"
        :disabled="switching"
        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border border-transparent transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
        :class="domain.auto_renew ? 'bg-primary' : 'bg-muted-foreground/40'"
        @click="toggle"
    >
        <span
            class="size-5 rounded-full bg-background shadow-xs transition-transform"
            :class="domain.auto_renew ? 'translate-x-5' : 'translate-x-0.5'"
        ></span>
    </button>
</template>
