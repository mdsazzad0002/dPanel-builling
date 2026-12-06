<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    CirclePause,
    CloudOff,
    Globe,
    RotateCw,
    Wrench,
} from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index as servicesIndex, show as showService } from '@/routes/services';
import { index, show } from '@/routes/services/dns';

const props = defineProps<{
    service: { id: number; plan_name: string };
    problem: 'inactive' | 'unavailable' | 'offline' | null;
    zones: { id: string; domain: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Hosting', href: servicesIndex() }] },
});

const empty = computed(() => {
    switch (props.problem) {
        case 'inactive':
            return {
                icon: CirclePause,
                title: 'Your hosting is not active',
                text: 'DNS records can be changed only while your hosting is active.',
            };
        case 'unavailable':
            return {
                icon: Wrench,
                title: 'Not available here',
                text: 'DNS records cannot be changed on this page for your hosting. Use your control panel instead.',
            };
        case 'offline':
            return {
                icon: CloudOff,
                title: 'The server does not answer right now',
                text: 'We could not load your DNS records. Try again in a minute.',
            };
        default:
            return {
                icon: Globe,
                title: 'No domains yet',
                text: 'Add a website or a domain in your control panel. Its DNS records then appear here.',
            };
    }
});
</script>

<template>
    <Head title="DNS records" />

    <div class="max-w-5xl px-4 py-6">
        <Link
            :href="showService(service.id)"
            class="mb-4 inline-flex items-center gap-1 rounded-sm text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <ChevronLeft class="size-4 shrink-0" aria-hidden="true" />
            {{ service.plan_name }}
        </Link>
        <Heading
            title="DNS records"
            description="Where your website, email and other services are found"
        />

        <div
            v-if="problem || !zones.length"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-16 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <component :is="empty.icon" class="size-6" aria-hidden="true" />
            </span>
            <h3 class="mt-4 font-medium">{{ empty.title }}</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                {{ empty.text }}
            </p>
            <Button class="mt-6" as-child>
                <Link v-if="problem === 'offline'" :href="index(service.id)">
                    <RotateCw aria-hidden="true" />
                    Try again
                </Link>
                <Link v-else :href="showService(service.id)">
                    Back to your hosting
                </Link>
            </Button>
        </div>

        <ul
            v-else
            class="divide-y overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-sm"
        >
            <li v-for="zone in zones" :key="zone.id">
                <Link
                    :href="show([service.id, zone.id])"
                    class="group flex items-center gap-4 px-5 py-4 transition-colors outline-none hover:bg-muted/50 focus-visible:bg-muted"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                    >
                        <Globe class="size-5" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1 font-medium break-all">{{
                        zone.domain
                    }}</span>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                        aria-hidden="true"
                    />
                </Link>
            </li>
        </ul>
    </div>
</template>
