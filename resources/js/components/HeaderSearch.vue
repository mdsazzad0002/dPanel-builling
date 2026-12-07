<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Globe, ReceiptText, Search, Server, UserRound } from '@lucide/vue';
import { onClickOutside, useDebounceFn, useEventListener } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { search } from '@/routes';
import { search as adminSearch } from '@/routes/admin';

type Result = {
    type: 'customer' | 'service' | 'domain' | 'invoice';
    title: string;
    detail: string | null;
    url: string;
};

const icons = {
    customer: UserRound,
    service: Server,
    domain: Globe,
    invoice: ReceiptText,
};

const page = usePage();
const isAdmin = computed(() => page.props.auth.user?.role === 'admin');

const box = useTemplateRef<HTMLElement>('box');
const input = useTemplateRef<HTMLInputElement>('input');
const text = ref('');
const results = ref<Result[] | null>(null);
const hasFailed = ref(false);
const isOpen = ref(false);
const active = ref(-1);
let request: AbortController | null = null;

const find = useDebounceFn(async () => {
    const q = text.value.trim();

    if (q.length < 2) {
        return;
    }

    const mine = new AbortController();
    request = mine;

    try {
        const response = await fetch(
            (isAdmin.value ? adminSearch : search).url({
                query: { search: q },
            }),
            {
                headers: { Accept: 'application/json' },
                signal: mine.signal,
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        results.value = (await response.json()) as Result[];
        hasFailed.value = false;
    } catch {
        if (mine.signal.aborted) {
            return;
        }

        results.value = null;
        hasFailed.value = true;
    }

    active.value = results.value?.length ? 0 : -1;
    isOpen.value = true;
}, 250);

function changed(): void {
    // An older answer must not come after this one.
    request?.abort();

    if (text.value.trim().length < 2) {
        isOpen.value = false;
        results.value = null;
    }

    void find();
}

function move(step: number): void {
    const count = results.value?.length ?? 0;

    if (count) {
        isOpen.value = true;
        active.value = (active.value + step + count) % count;
    }
}

function go(result: Result | undefined): void {
    if (!result) {
        return;
    }

    request?.abort();
    isOpen.value = false;
    text.value = '';
    results.value = null;
    input.value?.blur();
    router.visit(result.url);
}

onClickOutside(box, () => (isOpen.value = false));
useEventListener('keydown', (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        input.value?.focus();
    }
});
</script>

<template>
    <div ref="box" class="relative w-full max-w-sm">
        <Search
            class="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
            aria-hidden="true"
        />
        <input
            ref="input"
            v-model="text"
            type="text"
            role="combobox"
            class="h-9 w-full rounded-lg border bg-card pr-3 pl-9 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:pr-16"
            placeholder="Search"
            :aria-label="
                isAdmin
                    ? 'Search customers, hosting, domains and invoices'
                    : 'Search your hosting, domains and invoices'
            "
            aria-autocomplete="list"
            aria-controls="header-search-results"
            :aria-expanded="isOpen"
            :aria-activedescendant="
                isOpen && active >= 0 ? `header-search-${active}` : undefined
            "
            autocomplete="off"
            maxlength="100"
            @input="changed"
            @focus="isOpen = results !== null"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="isOpen && go(results?.[active])"
            @keydown.esc="isOpen = false"
            @keydown.tab="isOpen = false"
        />
        <kbd
            class="pointer-events-none absolute top-2 right-2 hidden rounded border bg-muted px-1.5 text-xs leading-5 text-muted-foreground sm:block"
            >Ctrl K</kbd
        >
        <div
            v-show="isOpen"
            class="absolute top-full right-0 z-50 mt-2 w-full min-w-64 overflow-hidden rounded-xl border bg-popover p-1 text-popover-foreground shadow-lg"
        >
            <ul id="header-search-results" role="listbox" aria-label="Results">
                <li
                    v-for="(result, position) in results ?? []"
                    :id="`header-search-${position}`"
                    :key="result.url"
                    role="option"
                    :aria-selected="position === active"
                    class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm"
                    :class="{ 'bg-accent': position === active }"
                    @mouseenter="active = position"
                    @mousedown.prevent
                    @click="go(result)"
                >
                    <component
                        :is="icons[result.type]"
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="min-w-0">
                        <span class="block truncate font-medium">{{
                            result.title
                        }}</span>
                        <span
                            v-if="result.detail"
                            class="block truncate text-xs text-muted-foreground"
                            >{{ result.detail }}</span
                        >
                    </span>
                </li>
            </ul>
            <p
                v-if="!results?.length"
                class="px-3 py-4 text-center text-sm text-muted-foreground"
                role="status"
            >
                {{
                    hasFailed
                        ? 'The search does not work right now. Try again.'
                        : 'Nothing found.'
                }}
            </p>
        </div>
    </div>
</template>
