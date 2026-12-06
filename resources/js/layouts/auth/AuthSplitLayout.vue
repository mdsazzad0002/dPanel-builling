<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Globe, ReceiptText, ShieldCheck } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { home } from '@/routes';

const page = usePage();
const year = new Date().getFullYear();

defineProps<{
    title?: string;
    description?: string;
}>();

const points = [
    { icon: Globe, text: 'Hosting and domains in one account' },
    { icon: ReceiptText, text: 'Clear invoices, pay online in seconds' },
    { icon: ShieldCheck, text: 'Your account protected by two-step login' },
];
</script>

<template>
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <!-- Brand panel: only on wide screens. -->
        <aside
            class="relative hidden overflow-hidden bg-[oklch(0.17_0.03_275)] p-10 text-white lg:flex lg:flex-col"
        >
            <div
                class="pointer-events-none absolute inset-0 opacity-90"
                style="
                    background:
                        radial-gradient(
                            70% 55% at 15% 10%,
                            color-mix(
                                in oklab,
                                var(--primary) 55%,
                                transparent
                            ),
                            transparent 70%
                        ),
                        radial-gradient(
                            50% 45% at 90% 90%,
                            color-mix(
                                in oklab,
                                var(--chart-2) 35%,
                                transparent
                            ),
                            transparent 70%
                        );
                "
            />
            <div
                class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,rgb(255_255_255/0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.05)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_80%)] [background-size:44px_44px]"
            />

            <Link
                :href="home()"
                class="relative flex items-center gap-2 text-white"
            >
                <AppLogo />
            </Link>

            <div class="relative mt-auto max-w-md">
                <h2
                    class="text-4xl leading-tight font-bold tracking-tight text-balance"
                >
                    {{
                        page.props.tagline ||
                        'Everything for your website, in one place.'
                    }}
                </h2>
                <ul class="mt-8 space-y-4">
                    <li
                        v-for="point in points"
                        :key="point.text"
                        class="flex items-center gap-3 text-white/80"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15 backdrop-blur"
                        >
                            <component
                                :is="point.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        {{ point.text }}
                    </li>
                </ul>
            </div>

            <p class="relative mt-16 text-sm text-white/50">
                © {{ year }} {{ page.props.name }}
            </p>
        </aside>

        <!-- The form. -->
        <main class="relative flex flex-col">
            <div class="flex items-center justify-between p-4 sm:p-6">
                <Link
                    :href="home()"
                    class="flex items-center gap-2 lg:invisible"
                    :aria-label="page.props.name"
                >
                    <AppLogoIcon class="size-8 fill-current text-primary" />
                </Link>
                <ThemeToggle />
            </div>

            <div class="flex flex-1 items-center justify-center px-6 pb-16">
                <div class="w-full max-w-sm">
                    <div class="mb-8 space-y-2">
                        <h1
                            v-if="title"
                            class="text-3xl font-bold tracking-tight"
                        >
                            {{ title }}
                        </h1>
                        <p v-if="description" class="text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>
