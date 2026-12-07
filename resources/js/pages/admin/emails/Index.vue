<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Globe, HardDrive, ReceiptText } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { edit, index } from '@/routes/admin/emails';

type Template = {
    key: string;
    group: string;
    label: string;
    subject: string;
    is_changed: boolean;
};

const props = defineProps<{ templates: Template[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Emails', href: index() }] },
});

const icons: Record<string, typeof Globe> = {
    Invoices: ReceiptText,
    Hosting: HardDrive,
    Domains: Globe,
};

const groups = computed(() => {
    const found = new Map<string, Template[]>();
    for (const template of props.templates) {
        found.set(template.group, [
            ...(found.get(template.group) ?? []),
            template,
        ]);
    }

    return [...found.entries()];
});
</script>

<template>
    <Head title="Emails" />

    <div class="max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Emails"
            description="What customers get by email. Change the words; the design and the button stay."
        />

        <section
            v-for="[group, templates] in groups"
            :key="group"
            class="rounded-2xl border bg-card shadow-sm"
            :aria-labelledby="`group-${group}`"
        >
            <h2
                :id="`group-${group}`"
                class="flex items-center gap-3 border-b px-5 py-4 font-medium"
            >
                <span
                    class="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary"
                >
                    <component
                        :is="icons[group] ?? ReceiptText"
                        class="size-4"
                        aria-hidden="true"
                    />
                </span>
                {{ group }}
            </h2>
            <ul class="divide-y">
                <li v-for="template in templates" :key="template.key">
                    <Link
                        :href="edit(template.key)"
                        class="flex items-center gap-3 px-5 py-3.5 transition-colors outline-none hover:bg-muted/50 focus-visible:bg-muted/50"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium">{{
                                    template.label
                                }}</span>
                                <Badge
                                    v-if="template.is_changed"
                                    variant="secondary"
                                    >Changed</Badge
                                >
                            </span>
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{ template.subject }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
