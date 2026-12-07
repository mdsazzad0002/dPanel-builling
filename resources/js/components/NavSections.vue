<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { reactive, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavSection } from '@/types';

const props = defineProps<{ home: NavItem; sections: NavSection[] }>();

const page = usePage();
const { state, isMobile, setOpen } = useSidebar();

/** The page itself, or one below it when no other item fits better. */
function isActive(item: NavItem): boolean {
    const path = page.url.split(/[?#]/)[0];
    const fits = (href: NavItem['href']) => {
        const url = toUrl(href).split(/[?#]/)[0];

        return path === url || (url !== '/' && path.startsWith(`${url}/`))
            ? url.length
            : 0;
    };
    const best = Math.max(
        ...props.sections.flatMap((section) =>
            section.items.map((other) => fits(other.href)),
        ),
    );

    return fits(item.href) > 0 && fits(item.href) === best;
}

const open = reactive<Record<string, boolean>>({});

// Where you are is always open; the others stay as you left them.
watch(
    () => page.url,
    () => {
        for (const section of props.sections) {
            open[section.title] =
                section.items.some(isActive) ||
                (open[section.title] ?? !section.isClosed);
        }
    },
    { immediate: true },
);

/** With only icons there is no room for the items, so it opens the menu first. */
function toggle(title: string, value: boolean): void {
    if (state.value === 'collapsed' && !isMobile.value) {
        setOpen(true);
        open[title] = true;
    } else {
        open[title] = value;
    }
}

const look =
    'h-10 font-medium data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-sm';
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    as-child
                    :is-active="page.url.split('?')[0] === toUrl(home.href)"
                    :tooltip="home.title"
                    :class="look"
                >
                    <Link :href="home.href">
                        <component :is="home.icon" />
                        <span>{{ home.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
            <template v-for="section in sections" :key="section.title">
                <SidebarMenuItem v-if="section.isLink">
                    <SidebarMenuButton
                        as-child
                        :is-active="section.items.some(isActive)"
                        :tooltip="section.title"
                        :class="look"
                    >
                        <Link :href="section.items[0].href">
                            <component :is="section.icon" />
                            <span>{{ section.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <Collapsible
                    v-else
                    :open="open[section.title]"
                    as-child
                    @update:open="toggle(section.title, $event)"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="section.title"
                                class="h-10 font-medium"
                            >
                                <component :is="section.icon" />
                                <span>{{ section.title }}</span>
                                <ChevronRight
                                    class="ml-auto transition-transform"
                                    :class="{
                                        'rotate-90': open[section.title],
                                    }"
                                    aria-hidden="true"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub class="my-1 gap-1">
                                <SidebarMenuSubItem
                                    v-for="item in section.items"
                                    :key="item.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="isActive(item)"
                                        class="h-8 data-[active=true]:bg-sidebar-primary data-[active=true]:font-medium data-[active=true]:text-sidebar-primary-foreground"
                                    >
                                        <Link
                                            :href="item.href"
                                            :aria-current="
                                                isActive(item)
                                                    ? 'page'
                                                    : undefined
                                            "
                                        >
                                            <span class="flex-1 truncate">{{
                                                item.title
                                            }}</span>
                                            <span
                                                v-if="item.count"
                                                class="rounded-full bg-red-600 px-1.5 text-xs font-semibold text-white tabular-nums"
                                                >{{ item.count
                                                }}<span class="sr-only">
                                                    {{ item.countOf }}</span
                                                ></span
                                            >
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
