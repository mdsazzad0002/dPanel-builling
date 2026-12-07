<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Ban,
    BellRing,
    CircleAlert,
    CircleCheck,
    FileText,
    Globe,
    PauseCircle,
} from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import { edit, update } from '@/routes/admin/automation';
import { index as emails } from '@/routes/admin/emails';
import { index as services } from '@/routes/admin/services';

const props = defineProps<{
    settings: {
        renew_days: number;
        reminder_days: string;
        auto_suspend: boolean;
        suspend_days: number;
        terminate_days: number;
        domain_renew_days: number;
    };
    ran_at: string | null;
    to_terminate: number;
    command: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Automation', href: edit() }] },
});

const form = useForm({ ...props.settings });

// Cron runs it every hour; two hours without a run means it does not.
const isRunning = computed(
    () =>
        props.ran_at !== null &&
        Date.now() - new Date(props.ran_at).getTime() < 2 * 3600 * 1000,
);

const reminderText = computed(() => {
    const days = form.reminder_days
        .split(',')
        .map((day) => day.trim())
        .filter(Boolean);

    return days.length
        ? `${days.join(' and ')} ${days.length === 1 && days[0] === '1' ? 'day' : 'days'} before`
        : 'no reminders';
});

const submit = () => form.submit(update(), { preserveScroll: true });
</script>

<template>
    <Head title="Automation" />

    <div class="max-w-3xl space-y-8 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Automation"
            description="Renewal invoices, reminders and suspensions happen by themselves, on these days"
        />

        <div
            class="flex items-start gap-3 rounded-xl border p-4 text-sm shadow-xs"
            :class="
                isRunning
                    ? 'bg-card'
                    : 'border-amber-500/40 bg-amber-500/5 text-amber-900 dark:text-amber-200'
            "
            role="status"
        >
            <component
                :is="isRunning ? CircleCheck : CircleAlert"
                class="mt-0.5 size-4.5 shrink-0"
                :class="isRunning ? 'text-emerald-600' : ''"
                aria-hidden="true"
            />
            <div class="min-w-0 space-y-1">
                <p v-if="isRunning" class="font-medium">
                    Running. Last run {{ formatDateTime(ran_at) }}.
                </p>
                <template v-else>
                    <p class="font-medium">
                        {{
                            ran_at
                                ? `Not run since ${formatDateTime(ran_at)}.`
                                : 'Not run yet.'
                        }}
                        Nothing below happens until cron runs every minute:
                    </p>
                    <code
                        class="block overflow-x-auto rounded-md bg-background/60 px-2 py-1.5 font-mono text-xs whitespace-nowrap"
                        >* * * * * {{ command }} >/dev/null 2>&1</code
                    >
                </template>
            </div>
        </div>

        <div
            v-if="to_terminate"
            class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm"
        >
            <p class="flex items-center gap-2">
                <Ban class="size-4 text-destructive" aria-hidden="true" />
                <span>
                    <span class="font-medium tabular-nums">{{
                        to_terminate
                    }}</span>
                    hosting
                    {{ to_terminate === 1 ? 'account waits' : 'accounts wait' }}
                    for you to terminate them.
                </span>
            </p>
            <Button variant="outline" size="sm" as-child>
                <Link :href="services({ query: { filter: 'terminate' } })"
                    >Show them</Link
                >
            </Button>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <section class="rounded-2xl border bg-card shadow-sm">
                <h2 class="border-b px-5 py-4 font-medium">
                    When hosting is due
                </h2>
                <ol class="divide-y">
                    <li class="flex gap-4 px-5 py-5">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <FileText class="size-4.5" aria-hidden="true" />
                        </span>
                        <div class="grid min-w-0 flex-1 gap-2">
                            <Label for="renew_days">Renewal invoice</Label>
                            <div class="flex items-center gap-2 text-sm">
                                <Input
                                    id="renew_days"
                                    v-model="form.renew_days"
                                    type="number"
                                    min="1"
                                    max="60"
                                    class="w-20 tabular-nums"
                                />
                                <span class="text-muted-foreground"
                                    >days before the due date</span
                                >
                            </div>
                            <p class="text-sm text-muted-foreground">
                                It is due on the day the paid time ends.
                            </p>
                            <InputError :message="form.errors.renew_days" />
                        </div>
                    </li>
                    <li class="flex gap-4 px-5 py-5">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <BellRing class="size-4.5" aria-hidden="true" />
                        </span>
                        <div class="grid min-w-0 flex-1 gap-2">
                            <Label for="reminder_days">Reminders</Label>
                            <div
                                class="flex flex-wrap items-center gap-2 text-sm"
                            >
                                <Input
                                    id="reminder_days"
                                    v-model="form.reminder_days"
                                    placeholder="7, 1"
                                    class="w-28 tabular-nums"
                                />
                                <span class="text-muted-foreground"
                                    >days before the due date</span
                                >
                            </div>
                            <p class="text-sm text-muted-foreground">
                                Now: {{ reminderText }}, and one email the day
                                after the due date. For every unpaid invoice.
                                Leave it empty for no reminders.
                            </p>
                            <InputError :message="form.errors.reminder_days" />
                        </div>
                    </li>
                    <li class="flex gap-4 px-5 py-5">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-800 dark:text-amber-300"
                        >
                            <PauseCircle class="size-4.5" aria-hidden="true" />
                        </span>
                        <div class="grid min-w-0 flex-1 gap-2">
                            <label
                                class="flex items-center gap-3 text-sm font-medium"
                            >
                                <input
                                    v-model="form.auto_suspend"
                                    type="checkbox"
                                    class="size-4 shrink-0 accent-primary"
                                />
                                Suspend hosting that is not paid
                            </label>
                            <div
                                class="flex items-center gap-2 text-sm"
                                :class="{ 'opacity-50': !form.auto_suspend }"
                            >
                                <Input
                                    id="suspend_days"
                                    v-model="form.suspend_days"
                                    type="number"
                                    min="0"
                                    max="60"
                                    class="w-20 tabular-nums"
                                    aria-label="Days after the due date"
                                    :disabled="!form.auto_suspend"
                                />
                                <span class="text-muted-foreground"
                                    >days after the due date</span
                                >
                            </div>
                            <p class="text-sm text-muted-foreground">
                                Websites and mail stop; the data is kept. When
                                the invoice is paid, the hosting works again by
                                itself. Once you restore it yourself, it is not
                                suspended again for the same invoice.
                            </p>
                            <InputError :message="form.errors.suspend_days" />
                        </div>
                    </li>
                    <li class="flex gap-4 px-5 py-5">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-destructive/10 text-destructive"
                        >
                            <Ban class="size-4.5" aria-hidden="true" />
                        </span>
                        <div class="grid min-w-0 flex-1 gap-2">
                            <Label for="terminate_days"
                                >Ask you to terminate</Label
                            >
                            <div class="flex items-center gap-2 text-sm">
                                <Input
                                    id="terminate_days"
                                    v-model="form.terminate_days"
                                    type="number"
                                    min="1"
                                    max="365"
                                    class="w-20 tabular-nums"
                                />
                                <span class="text-muted-foreground"
                                    >days after the due date</span
                                >
                            </div>
                            <p class="text-sm text-muted-foreground">
                                You get one email, and the account shows under
                                All hosting, To terminate. Nothing is ever
                                terminated by itself.
                            </p>
                            <InputError :message="form.errors.terminate_days" />
                        </div>
                    </li>
                </ol>
            </section>

            <section class="rounded-2xl border bg-card shadow-sm">
                <h2 class="border-b px-5 py-4 font-medium">Domains</h2>
                <div class="flex gap-4 px-5 py-5">
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                    >
                        <Globe class="size-4.5" aria-hidden="true" />
                    </span>
                    <div class="grid min-w-0 flex-1 gap-2">
                        <Label for="domain_renew_days">Renewal invoice</Label>
                        <div class="flex items-center gap-2 text-sm">
                            <Input
                                id="domain_renew_days"
                                v-model="form.domain_renew_days"
                                type="number"
                                min="1"
                                max="90"
                                class="w-20 tabular-nums"
                            />
                            <span class="text-muted-foreground"
                                >days before the domain ends</span
                            >
                        </div>
                        <p class="text-sm text-muted-foreground">
                            For one year, only when the customer has automatic
                            renewal on. It is renewed at the registrar once it
                            is paid.
                        </p>
                        <InputError :message="form.errors.domain_renew_days" />
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-4">
                <Button :disabled="form.processing">Save</Button>
                <Link
                    :href="emails()"
                    class="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >Change the words of the emails</Link
                >
            </div>
        </form>
    </div>
</template>
