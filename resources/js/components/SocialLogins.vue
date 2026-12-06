<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import { Button } from '@/components/ui/button';
import { confirm, login } from '@/routes/social';
import type { SocialProvider } from '@/types';

withDefaults(
    defineProps<{
        providers: SocialProvider[];
        intent?: 'login' | 'confirm';
    }>(),
    { intent: 'login' },
);

const page = usePage();
</script>

<template>
    <div v-if="providers.length || page.props.errors.social" class="grid gap-2">
        <InputError :message="page.props.errors.social" class="text-center" />
        <Button
            v-for="provider in providers"
            :key="provider.key"
            variant="outline"
            class="w-full"
            as-child
        >
            <!-- Not an Inertia link: it leaves the site. -->
            <a :href="(intent === 'login' ? login : confirm).url(provider.key)">
                <SocialIcon :provider="provider.key" />
                Continue with {{ provider.label }}
            </a>
        </Button>
    </div>
</template>
