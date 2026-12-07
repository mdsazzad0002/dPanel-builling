<script setup lang="ts">
import { Form, Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, RotateCcw } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, update } from '@/routes/admin/emails';

const props = defineProps<{
    template: {
        key: string;
        label: string;
        subject: string;
        body: string;
        is_changed: boolean;
    };
    default: { subject: string; body: string };
    placeholders: Record<string, string>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: index() }] },
});

const page = usePage();
const form = useForm({
    subject: props.template.subject,
    body: props.template.body,
});
const body = ref<HTMLTextAreaElement | null>(null);
const resetOpen = ref(false);

const company = computed(() => String(page.props.name ?? 'Your company'));

// Made-up values, only to see how it reads.
const samples = computed<Record<string, string>>(() => ({
    name: 'Ayesha Rahman',
    company: company.value,
    invoice_number: 'INV-000123',
    total: '৳1,100',
    balance: '৳1,100',
    due_date: 'Apr 1, 2027',
    suspend_date: 'Apr 4, 2027',
    amount: '৳1,100',
    reason: 'The transaction ID was not found.',
    plan: 'Business',
    delete_date: 'May 1, 2027',
    domain: 'example.com',
    end_date: 'Apr 1, 2028',
    nameservers: 'ns1.example.net, ns2.example.net',
}));

const fill = (text: string) =>
    text.replace(/\{([a-z_]+)\}/g, (match, name: string) =>
        name in props.placeholders ? (samples.value[name] ?? match) : match,
    );

const preview = computed(() => ({
    subject: fill(form.subject),
    paragraphs: form.body
        .split(/\n\s*\n/)
        .map((paragraph) => fill(paragraph.trim()))
        .filter(Boolean),
}));

const isDefault = computed(
    () =>
        form.subject === props.default.subject &&
        form.body === props.default.body,
);

const token = (name: string) => '{' + name + '}';

function insert(name: string): void {
    const element = body.value;
    const text = token(name);
    if (!element) {
        form.body += text;

        return;
    }
    const start = element.selectionStart;
    form.body =
        form.body.slice(0, start) +
        text +
        form.body.slice(element.selectionEnd);
    requestAnimationFrame(() => {
        element.focus();
        element.setSelectionRange(start + text.length, start + text.length);
    });
}

const submit = () =>
    form.submit(update(props.template.key), { preserveScroll: true });
</script>

<template>
    <Head :title="`Email: ${template.label}`" />

    <div class="space-y-6">
        <Link
            :href="index()"
            class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            All emails
        </Link>
        <Heading
            variant="small"
            :title="template.label"
            description="A paragraph with a placeholder that has no value, such as a reason that was not given, is left out."
        />

        <div class="grid gap-6 lg:grid-cols-2">
            <form
                class="min-w-0 space-y-5 self-start rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                @submit.prevent="submit"
            >
                <div class="grid gap-2">
                    <Label for="subject">Subject</Label>
                    <Input
                        id="subject"
                        v-model="form.subject"
                        maxlength="200"
                    />
                    <InputError :message="form.errors.subject" />
                </div>
                <div class="grid gap-2">
                    <Label for="body">Text</Label>
                    <textarea
                        id="body"
                        ref="body"
                        v-model="form.body"
                        rows="10"
                        maxlength="5000"
                        aria-describedby="body-hint"
                        class="w-full rounded-2xl border border-input bg-card px-3 py-2 text-sm shadow-sm outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                    />
                    <p id="body-hint" class="text-sm text-muted-foreground">
                        An empty line starts a new paragraph.
                    </p>
                    <InputError :message="form.errors.body" />
                </div>

                <div class="space-y-2">
                    <p class="text-sm font-medium">Placeholders</p>
                    <p class="text-sm text-muted-foreground">
                        Click one to put it in the text.
                    </p>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="(label, name) in placeholders" :key="name">
                            <button
                                type="button"
                                class="rounded-md border bg-muted/40 px-2 py-1 text-left text-xs transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                :title="label"
                                @click="insert(String(name))"
                            >
                                <code class="font-mono">{{
                                    token(String(name))
                                }}</code>
                                <span class="ml-1.5 text-muted-foreground">{{
                                    label
                                }}</span>
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <Button :disabled="form.processing || !form.isDirty"
                        >Save</Button
                    >
                    <Dialog v-if="template.is_changed" v-model:open="resetOpen">
                        <DialogTrigger as-child>
                            <Button variant="ghost" type="button">
                                <RotateCcw aria-hidden="true" />
                                Use the original
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>Use the original email?</DialogTitle>
                            <DialogDescription>
                                Your changes to this email are removed, and the
                                words it came with are used again.
                            </DialogDescription>
                            <Form
                                v-bind="destroy.form(template.key)"
                                v-slot="{ processing }"
                                :options="{ preserveScroll: true }"
                                @success="
                                    resetOpen = false;
                                    form.defaults({
                                        subject: props.default.subject,
                                        body: props.default.body,
                                    });
                                    form.reset();
                                "
                            >
                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button
                                            variant="secondary"
                                            type="button"
                                            >Cancel</Button
                                        >
                                    </DialogClose>
                                    <Button type="submit" :disabled="processing"
                                        >Use the original</Button
                                    >
                                </DialogFooter>
                            </Form>
                        </DialogContent>
                    </Dialog>
                    <span
                        v-else-if="!isDefault"
                        class="text-sm text-muted-foreground"
                        >Not saved yet</span
                    >
                </div>
            </form>

            <section
                aria-labelledby="preview-title"
                class="min-w-0 lg:sticky lg:top-6 lg:self-start"
            >
                <h2
                    id="preview-title"
                    class="mb-2 text-sm font-medium text-muted-foreground"
                >
                    Preview, with made-up values
                </h2>
                <div
                    class="overflow-hidden rounded-2xl border bg-card shadow-sm"
                >
                    <div class="border-b bg-muted/40 px-5 py-3">
                        <p class="text-xs text-muted-foreground">
                            From {{ company }}
                        </p>
                        <p class="font-medium break-words">
                            {{ preview.subject }}
                        </p>
                    </div>
                    <div class="space-y-3 px-5 py-5 text-sm leading-relaxed">
                        <p
                            v-for="(paragraph, i) in preview.paragraphs"
                            :key="i"
                            class="break-words whitespace-pre-line"
                        >
                            {{ paragraph }}
                        </p>
                        <span
                            class="mt-2 inline-block rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                            aria-hidden="true"
                            >Button</span
                        >
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
