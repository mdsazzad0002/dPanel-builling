<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SocialIcon from '@/components/SocialIcon.vue';
import { Button } from '@/components/ui/button';
import { connect, disconnect } from '@/routes/social';
import type { SocialProvider } from '@/types';

defineProps<{ providers: SocialProvider[]; connected: string[] }>();

const page = usePage();
</script>

<template>
    <div v-if="providers.length" class="space-y-6">
        <Heading
            variant="small"
            title="Connected accounts"
            description="Log in with these instead of your password"
        />
        <InputError :message="page.props.errors.social" />
        <div
            v-for="provider in providers"
            :key="provider.key"
            class="flex items-center justify-between gap-4 rounded-2xl border bg-card p-4 shadow-sm"
        >
            <span class="flex items-center gap-3 text-sm font-medium">
                <SocialIcon :provider="provider.key" />
                {{ provider.label }}
            </span>
            <Form
                v-if="connected.includes(provider.key)"
                v-bind="disconnect.form(provider.key)"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    :disabled="processing"
                    >Disconnect {{ provider.label }}</Button
                >
            </Form>
            <Button v-else variant="outline" size="sm" as-child>
                <a :href="connect.url(provider.key)"
                    >Connect {{ provider.label }}</a
                >
            </Button>
        </div>
    </div>
</template>
