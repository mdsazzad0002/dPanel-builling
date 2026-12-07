<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useTemplateRef, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { settingPages } from '@/lib/settingPages';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

// The breadcrumbs are for the layout around this one.
defineOptions({ inheritAttrs: false });

const page = usePage();
const nav = useTemplateRef<HTMLElement>('nav');

const isCurrent = (item: NavItem) => {
    const path = page.url.split('?')[0];

    return path === toUrl(item.href) || path.startsWith(`${toUrl(item.href)}/`);
};

// On a phone the tabs do not all fit.
watch(
    () => [page.url, nav.value],
    () => {
        const current = nav.value?.querySelector<HTMLElement>('[aria-current]');

        if (nav.value && current) {
            nav.value.scrollLeft = current.offsetLeft - 16;
        }
    },
    { flush: 'post' },
);
</script>

<template>
    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Settings"
            description="How your company, your shop and your customers' accounts work"
        />
        <nav
            ref="nav"
            class="relative -mt-2 mb-6 flex gap-1 overflow-x-auto border-b"
            aria-label="Settings"
        >
            <Link
                v-for="item in settingPages"
                :key="item.title"
                :href="item.href"
                class="border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                :class="
                    isCurrent(item)
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="isCurrent(item) ? 'page' : undefined"
                >{{ item.title }}</Link
            >
        </nav>
        <slot />
    </div>
</template>
