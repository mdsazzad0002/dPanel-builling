<script setup lang="ts">
import type { Page } from '@inertiajs/core';
import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    CircleAlert,
    Clock,
    Copy,
    Globe,
    KeyRound,
    Lock,
    LockOpen,
    Network,
    Plus,
    RefreshCw,
    X,
} from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import DomainStatusBadge from '@/components/DomainStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatMoney } from '@/lib/format';
import {
    autoRenew,
    code,
    index,
    lock,
    nameservers,
    renew,
} from '@/routes/domains';
import { show as showInvoice } from '@/routes/invoices';
import { index as dnsRecords } from '@/routes/services/dns';
import type { DomainRow } from '@/types/domain';

const props = defineProps<{
    domain: DomainRow & {
        /** Only there when the domain ends soon. */
        days_left: number | null;
        currency: string;
        /** Null when we do not know. */
        is_locked: boolean | null;
        nameservers: string[];
        registered_at: string | null;
    };
    can_manage: boolean;
    /** The staff do the changes at the registrar. */
    is_by_hand: boolean;
    /** The customer gave their password a short while ago. */
    is_confirmed: boolean;
    our_nameservers: string[];
    open_renewal: { years: number; unpaid_invoice: number | null } | null;
    renewals: {
        years: number;
        until: string;
        tax_name: string | null;
        tax: number;
        /** With tax. */
        total: number;
    }[];
    hosting: { id: number; plan_name: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Domains', href: index() }] },
});

const page = usePage();

const yearsText = (years: number) =>
    `${years} ${years === 1 ? 'year' : 'years'}`;

const notice = computed(() => {
    const { status, days_left, auto_renew } = props.domain;

    switch (status) {
        case 'pending':
            return {
                icon: Clock,
                tone: 'border-sky-500/30 bg-sky-500/10',
                title: 'We are arranging your domain',
                text: 'Your order is paid. You will get an email when the next step is done. There is nothing you need to do.',
            };
        case 'transferring':
            return {
                icon: Clock,
                tone: 'border-sky-500/30 bg-sky-500/10',
                title: 'Your domain is on its way to us',
                text: 'This can take up to a week. Your old registrar may send you an email; approve the transfer there. We will email you when it has arrived.',
            };
        case 'expired':
            return {
                icon: CircleAlert,
                tone: 'border-red-500/30 bg-red-500/10',
                title: 'Your domain has expired',
                text: 'Your website and email on it may stop working. Renew it soon, or you can lose it.',
            };
        case 'closed':
            return {
                icon: CircleAlert,
                tone: 'bg-muted/50',
                title: 'This domain is no longer with us',
                text: 'You cannot change or renew it here. Contact us if you think this is wrong.',
            };
        default:
            return days_left === null || props.open_renewal
                ? null
                : {
                      icon: CircleAlert,
                      tone: 'border-amber-500/30 bg-amber-500/10',
                      title:
                          days_left === 0
                              ? 'Your domain ends today'
                              : `Your domain ends in ${days_left} ${days_left === 1 ? 'day' : 'days'}`,
                      text: auto_renew
                          ? 'Renew it now, or pay the invoice that we send you.'
                          : 'Automatic renewal is off, so renew it yourself if you want to keep it.',
                  };
    }
});
const isRenewable = computed(
    () => props.domain.status === 'active' || props.domain.status === 'expired',
);

/** A success stays where the customer is; an error is at the top of the page. */
const stay = {
    preserveScroll: (next: Page) =>
        next.component === page.component && !next.props.errors.domain,
};

const years = ref(1);
const renewal = computed(
    () =>
        props.renewals.find((option) => option.years === years.value) ??
        props.renewals[0],
);

const MIN_NAMESERVERS = 2;
const MAX_NAMESERVERS = 6;
const filled = (names: string[]) => [
    ...names,
    ...Array<string>(Math.max(0, MIN_NAMESERVERS - names.length)).fill(''),
];
const nameserverForm = useForm({
    nameservers: filled(props.domain.nameservers),
});
const useOurs = () => {
    nameserverForm.nameservers = filled(props.our_nameservers);
    nameserverForm.clearErrors();
};
const saveNameservers = () =>
    nameserverForm.put(nameservers(props.domain.id).url, stay);
// The server cleans what was typed.
watch(
    () => props.domain.nameservers.join(),
    () => {
        nameserverForm.defaults({
            nameservers: filled(props.domain.nameservers),
        });
        nameserverForm.reset();
    },
);

const switching = ref(false);
const switchAutoRenew = () =>
    router.put(
        autoRenew(props.domain.id).url,
        { auto_renew: !props.domain.auto_renew },
        {
            ...stay,
            onStart: () => (switching.value = true),
            onFinish: () => (switching.value = false),
        },
    );

type Step = 'lock' | 'unlock' | 'code';
const steps: Record<Step, { title: string; text: string; button: string }> = {
    lock: {
        title: 'Lock this domain?',
        text: 'Nobody can move it to another registrar while it is locked. Your website and email keep working.',
        button: 'Lock domain',
    },
    unlock: {
        title: 'Unlock this domain?',
        text: 'Only do this to move it to another registrar. While it is unlocked, anyone with the auth code can take it. We send you an email about it.',
        button: 'Unlock domain',
    },
    code: {
        title: 'Show the auth code?',
        text: 'Whoever has this code can move your domain away. Give it only to your new registrar. We send you an email about it.',
        button: 'Show auth code',
    },
};
const step = ref<Step>('unlock');
const isAsking = ref(false);
const isBusy = ref(false);
const ask = (next: Step) => {
    step.value = next;
    isAsking.value = true;
};

// The server may ask for the password first. After that the customer comes
// back here, and goes on with what they were doing.
const unfinished = `domain-${props.domain.id}-step`;
const go = () => {
    const doing = step.value;
    const options = {
        ...stay,
        onStart: () => (isBusy.value = true),
        onSuccess: (next: Page) => {
            if (next.component === 'auth/ConfirmPassword') {
                sessionStorage.setItem(unfinished, doing);
            }
        },
        onFinish: () => {
            isBusy.value = false;
            isAsking.value = false;
        },
    };

    if (doing === 'code') {
        router.post(code(props.domain.id).url, {}, options);
    } else {
        router.put(
            lock(props.domain.id).url,
            { locked: doing === 'lock' },
            options,
        );
    }
};
onMounted(() => {
    const next = sessionStorage.getItem(unfinished);
    sessionStorage.removeItem(unfinished);

    if (next && next in steps && props.is_confirmed && props.can_manage) {
        ask(next as Step);
    }
});

// Only in this one answer; gone after the next visit.
const authCode = computed(() => page.flash.auth_code as string | undefined);
const { copy, copied } = useClipboard({ legacy: true });
</script>

<template>
    <Head :title="domain.name" />

    <div class="max-w-5xl space-y-6 px-4 py-6">
        <section
            class="rounded-xl border bg-card text-card-foreground shadow-xs"
        >
            <div class="flex min-w-0 items-center gap-4 p-5 sm:p-6">
                <span
                    class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                >
                    <Globe class="size-6" aria-hidden="true" />
                </span>
                <div class="min-w-0 space-y-1.5">
                    <h1
                        class="text-xl font-semibold tracking-tight break-words"
                    >
                        {{ domain.name }}
                    </h1>
                    <DomainStatusBadge :status="domain.status" />
                </div>
            </div>
            <dl
                v-if="isRenewable"
                class="grid gap-5 border-t p-5 text-sm sm:grid-cols-3 sm:px-6"
            >
                <div>
                    <dt class="text-muted-foreground">
                        {{
                            domain.status === 'expired'
                                ? 'Ended on'
                                : 'End date'
                        }}
                    </dt>
                    <dd class="mt-1 font-medium tabular-nums">
                        {{
                            domain.expires_at
                                ? formatDate(domain.expires_at)
                                : 'Not known yet'
                        }}
                    </dd>
                </div>
                <div v-if="domain.registered_at">
                    <dt class="text-muted-foreground">Registered on</dt>
                    <dd class="mt-1 font-medium tabular-nums">
                        {{ formatDate(domain.registered_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Automatic renewal</dt>
                    <dd class="mt-1 font-medium">
                        {{ domain.auto_renew ? 'On' : 'Off' }}
                    </dd>
                </div>
            </dl>
        </section>

        <p
            v-if="page.props.errors.domain"
            role="alert"
            class="rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm"
        >
            {{ page.props.errors.domain }}
        </p>

        <div
            v-if="notice"
            class="flex gap-3 rounded-xl border p-4 text-sm sm:p-5"
            :class="notice.tone"
        >
            <component
                :is="notice.icon"
                class="mt-0.5 size-5 shrink-0"
                aria-hidden="true"
            />
            <div class="min-w-0 space-y-1">
                <h2 class="font-medium">{{ notice.title }}</h2>
                <p class="break-words">{{ notice.text }}</p>
            </div>
        </div>

        <section
            v-if="isRenewable"
            class="rounded-xl border bg-card text-card-foreground shadow-xs"
        >
            <div class="flex gap-4 p-5 sm:p-6">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                >
                    <RefreshCw class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-medium">Renewal</h2>

                    <div
                        v-if="open_renewal"
                        class="mt-0.5 flex flex-wrap items-center justify-between gap-4 text-sm"
                    >
                        <p class="text-muted-foreground">
                            {{
                                open_renewal.unpaid_invoice
                                    ? `Your renewal for ${yearsText(open_renewal.years)} is done when the invoice is paid.`
                                    : `Your renewal for ${yearsText(open_renewal.years)} is ordered. We will email you when it is done.`
                            }}
                        </p>
                        <Button v-if="open_renewal.unpaid_invoice" as-child>
                            <Link
                                :href="showInvoice(open_renewal.unpaid_invoice)"
                                >View invoice</Link
                            >
                        </Button>
                    </div>

                    <p
                        v-else-if="!renewal"
                        class="mt-0.5 text-sm text-muted-foreground"
                    >
                        You cannot renew this domain here right now. Contact us
                        if it ends soon.
                    </p>

                    <template v-else>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            The years are added to the end date. You get an
                            invoice first.
                        </p>
                        <Form
                            v-bind="renew.form(domain.id)"
                            :transform="
                                () => ({
                                    years: renewal?.years,
                                    total: renewal?.total,
                                })
                            "
                            class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-4"
                            v-slot="{ processing }"
                        >
                            <div class="grid w-full gap-2 sm:w-40">
                                <Label for="years">Renew for</Label>
                                <select
                                    id="years"
                                    v-model="years"
                                    class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                                >
                                    <option
                                        v-for="option in renewals"
                                        :key="option.years"
                                        :value="option.years"
                                        class="bg-background text-foreground"
                                    >
                                        {{ yearsText(option.years) }}
                                    </option>
                                </select>
                            </div>
                            <div class="min-w-0 flex-1" aria-live="polite">
                                <p class="text-2xl font-semibold tabular-nums">
                                    {{
                                        formatMoney(
                                            renewal.total,
                                            domain.currency,
                                        )
                                    }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    <template v-if="renewal.tax"
                                        >Includes
                                        {{
                                            formatMoney(
                                                renewal.tax,
                                                domain.currency,
                                            )
                                        }}
                                        {{ renewal.tax_name }}. </template
                                    >Yours until
                                    {{ formatDate(renewal.until) }}
                                </p>
                            </div>
                            <Button
                                type="submit"
                                size="lg"
                                class="w-full sm:w-auto"
                                :disabled="processing"
                            >
                                <Spinner v-if="processing" />
                                Renew domain
                            </Button>
                        </Form>
                    </template>
                </div>
            </div>
            <div
                class="flex items-start justify-between gap-4 border-t p-5 text-sm sm:px-6"
            >
                <div class="min-w-0">
                    <h3 id="auto-renew" class="font-medium">
                        Automatic renewal
                    </h3>
                    <p
                        id="auto-renew-help"
                        class="mt-0.5 text-muted-foreground"
                    >
                        {{
                            domain.auto_renew
                                ? 'We send you an invoice before the domain ends. Nothing is renewed until you pay it.'
                                : 'We do not send you an invoice. The domain ends if you do not renew it yourself.'
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="domain.auto_renew"
                    aria-labelledby="auto-renew"
                    aria-describedby="auto-renew-help"
                    :disabled="switching"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border border-transparent transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
                    :class="
                        domain.auto_renew
                            ? 'bg-primary'
                            : 'bg-muted-foreground/40'
                    "
                    @click="switchAutoRenew"
                >
                    <span
                        class="size-5 rounded-full bg-background shadow-xs transition-transform"
                        :class="
                            domain.auto_renew
                                ? 'translate-x-5'
                                : 'translate-x-0.5'
                        "
                    ></span>
                </button>
            </div>
        </section>

        <section
            v-if="
                domain.status !== 'closed' &&
                (can_manage || domain.nameservers.length)
            "
            class="flex gap-4 rounded-xl border bg-card p-5 text-card-foreground shadow-xs sm:p-6"
        >
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
            >
                <Network class="size-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="font-medium">Nameservers</h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    They decide where your website and email are.
                    <template v-if="can_manage"
                        >A change can take up to two days to work
                        everywhere.</template
                    >
                    <template v-else-if="is_by_hand"
                        >Contact us if you want to change them; we do that by
                        hand for this domain.</template
                    >
                    <template v-else-if="domain.status === 'expired'"
                        >You can change them again after you renew.</template
                    >
                    <template v-else
                        >You can change them when the domain is
                        active.</template
                    >
                </p>

                <form
                    v-if="can_manage"
                    class="mt-4 max-w-xl"
                    @submit.prevent="saveNameservers"
                >
                    <ol class="space-y-2">
                        <li
                            v-for="(_, position) in nameserverForm.nameservers"
                            :key="position"
                            class="flex gap-2"
                        >
                            <Input
                                v-model="nameserverForm.nameservers[position]"
                                :aria-label="`Nameserver ${position + 1}`"
                                :aria-invalid="
                                    !!nameserverForm.errors.nameservers
                                "
                                :placeholder="`ns${position + 1}.example.com`"
                                :required="position < MIN_NAMESERVERS"
                                maxlength="254"
                                autocapitalize="none"
                                autocomplete="off"
                                spellcheck="false"
                            />
                            <Button
                                v-if="
                                    nameserverForm.nameservers.length >
                                    MIN_NAMESERVERS
                                "
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove nameserver ${position + 1}`"
                                @click="
                                    nameserverForm.nameservers.splice(
                                        position,
                                        1,
                                    )
                                "
                            >
                                <X aria-hidden="true" />
                            </Button>
                        </li>
                    </ol>
                    <InputError
                        class="mt-2"
                        :message="nameserverForm.errors.nameservers"
                    />
                    <div class="mt-2 flex flex-wrap gap-2">
                        <Button
                            v-if="
                                nameserverForm.nameservers.length <
                                MAX_NAMESERVERS
                            "
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="nameserverForm.nameservers.push('')"
                        >
                            <Plus aria-hidden="true" />
                            Add nameserver
                        </Button>
                        <Button
                            v-if="our_nameservers.length"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="useOurs"
                        >
                            Use our nameservers
                        </Button>
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="mt-4 w-full sm:w-auto"
                        :disabled="
                            nameserverForm.processing || !nameserverForm.isDirty
                        "
                    >
                        <Spinner v-if="nameserverForm.processing" />
                        Save nameservers
                    </Button>
                </form>
                <ul v-else class="mt-4 space-y-1.5 text-sm font-medium">
                    <li
                        v-for="name in domain.nameservers"
                        :key="name"
                        class="break-all"
                    >
                        {{ name }}
                    </li>
                </ul>

                <p
                    v-if="hosting.length && our_nameservers.length"
                    class="mt-5 border-t pt-4 text-sm text-muted-foreground"
                >
                    With our nameservers, you change the DNS in your hosting:
                    <template
                        v-for="(service, position) in hosting"
                        :key="service.id"
                        ><template v-if="position">, </template
                        ><Link
                            :href="dnsRecords(service.id)"
                            class="font-medium text-foreground underline underline-offset-4 hover:text-primary"
                            >DNS records<template v-if="hosting.length > 1">
                                ({{ service.plan_name }})</template
                            ></Link
                        ></template
                    >
                </p>
            </div>
        </section>

        <section
            v-if="can_manage"
            class="rounded-xl border bg-card text-card-foreground shadow-xs"
        >
            <div class="flex gap-4 p-5 sm:p-6">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg"
                    :class="
                        domain.is_locked === false
                            ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                            : 'bg-primary/10 text-primary'
                    "
                >
                    <component
                        :is="domain.is_locked === false ? LockOpen : Lock"
                        class="size-5"
                        aria-hidden="true"
                    />
                </span>
                <div
                    class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-4"
                >
                    <div class="min-w-0 text-sm sm:flex-1">
                        <h2 class="text-base font-medium">
                            {{
                                domain.is_locked === null
                                    ? 'Transfer lock'
                                    : domain.is_locked
                                      ? 'Your domain is locked'
                                      : 'Your domain is unlocked'
                            }}
                        </h2>
                        <p class="mt-0.5 text-muted-foreground">
                            {{
                                domain.is_locked === null
                                    ? 'We do not know if the lock is on. A locked domain cannot be moved to another registrar.'
                                    : domain.is_locked
                                      ? 'Nobody can move it to another registrar.'
                                      : 'It can be moved to another registrar. Lock it again if you are not moving it.'
                            }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="domain.is_locked !== true"
                            variant="outline"
                            @click="ask('lock')"
                            >Lock</Button
                        >
                        <Button
                            v-if="domain.is_locked !== false"
                            variant="outline"
                            @click="ask('unlock')"
                            >Unlock</Button
                        >
                    </div>
                </div>
            </div>
            <div class="flex gap-4 border-t p-5 sm:p-6">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground"
                >
                    <KeyRound class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <div
                        class="flex flex-wrap items-center justify-between gap-4"
                    >
                        <div class="min-w-0 text-sm sm:flex-1">
                            <h2 class="text-base font-medium">Auth code</h2>
                            <p class="mt-0.5 text-muted-foreground">
                                {{
                                    domain.is_locked === false
                                        ? 'Your new registrar asks for this code when you move the domain.'
                                        : 'You need this code to move to another registrar. Unlock the domain first to see it.'
                                }}
                            </p>
                        </div>
                        <Button
                            v-if="domain.is_locked === false && !authCode"
                            variant="outline"
                            @click="ask('code')"
                            >Show auth code</Button
                        >
                    </div>
                    <div
                        v-if="authCode"
                        role="status"
                        class="mt-4 rounded-lg bg-muted/60 p-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <code
                                class="min-w-0 text-base font-semibold break-all select-all"
                                >{{ authCode }}</code
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="copy(authCode)"
                            >
                                <component
                                    :is="copied ? Check : Copy"
                                    aria-hidden="true"
                                />
                                {{ copied ? 'Copied' : 'Copy' }}
                            </Button>
                        </div>
                        <p class="mt-2 text-sm text-muted-foreground">
                            You see it only once. Copy it before you leave this
                            page.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <Dialog v-model:open="isAsking">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{ steps[step].title }}</DialogTitle>
                    <DialogDescription>{{
                        steps[step].text
                    }}</DialogDescription>
                </DialogHeader>
                <p v-if="!is_confirmed" class="text-sm text-muted-foreground">
                    First you confirm that it is you. Then you come back here.
                </p>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button :disabled="isBusy" @click="go">
                        <Spinner v-if="isBusy" />
                        {{ steps[step].button }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
