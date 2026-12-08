<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import PageHeader from '@/components/admin/PageHeader.vue';
import SyncSection from '@/components/admin/SyncSection.vue';
import InputError from '@/components/InputError.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { index } from '@/routes/admin/servers';
import { store } from '@/routes/admin/servers/sync';
import { show as showService } from '@/routes/admin/services';
import type {
    AccountChoice,
    PackageChoice,
    PanelAccount,
    PanelPackage,
    PanelWebsite,
    SyncPlan,
    WebsiteChoice,
} from '@/types/sync';

const props = defineProps<{
    server: { id: number; name: string; url: string };
    /** The panel could not be read. */
    error: string | null;
    accounts: PanelAccount[];
    websites: PanelWebsite[];
    packages: PanelPackage[];
    plans: SyncPlan[];
    /** Sold here, but not on the panel. */
    missing: { id: number; plan_name: string; email: string }[];
    currency: string;
    at_once: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

const page = usePage();
const problems = computed(
    () => (page.flash.problems as string[] | undefined) ?? [],
);

const accountChoices = reactive<Record<number, AccountChoice>>({});
const websiteChoices = reactive<Record<string, WebsiteChoice>>({});
const packageChoices = reactive<Record<string, PackageChoice>>({});

const nextMonth = () => {
    const date = new Date();
    date.setDate(date.getDate() + 30);

    return date.toISOString().slice(0, 10);
};

// Again after each save: the list of the panel is new then.
watch(
    () => [props.accounts, props.websites, props.packages],
    () => {
        for (const item of props.accounts) {
            accountChoices[item.user_id] = {
                action: item.kept ? 'keep' : '',
                price: '',
                next_due_at: nextMonth(),
            };
        }

        for (const item of props.websites) {
            websiteChoices[item.id] = item.kept ? 'keep' : '';
        }

        for (const item of props.packages) {
            packageChoices[item.slug] = item.kept ? 'keep' : '';
        }
    },
    { immediate: true },
);

const accountById = computed(
    () => new Map(props.accounts.map((item) => [item.user_id, item])),
);
const prices = computed(() =>
    props.plans.flatMap((plan) =>
        plan.prices.map((price) => ({
            value: `${plan.id}:${price.cycle}`,
            label: `${plan.name}, ${formatMoney(price.amount, props.currency)} (${cycleLabels[price.cycle]})`,
        })),
    ),
);

const isNew = (action: string, kept: boolean) =>
    action !== '' && !(action === 'keep' && kept);

const chosen = computed(() => ({
    accounts: props.accounts
        .filter(
            (item) =>
                item.service_id === null &&
                isNew(accountChoices[item.user_id].action, item.kept),
        )
        .map((item) => {
            const choice = accountChoices[item.user_id];
            const [plan, cycle] = choice.price.split(':');
            const bill = choice.action === 'bill';

            return {
                user_id: item.user_id,
                email: item.email,
                action: choice.action,
                plan_id: bill && plan ? Number(plan) : null,
                cycle: bill && cycle ? cycle : null,
                next_due_at: bill ? choice.next_due_at : null,
            };
        }),
    websites: props.websites
        .filter((item) => isNew(websiteChoices[item.id], item.kept))
        .map((item) => {
            const [action, owner] = websiteChoices[item.id].split(':');

            return {
                id: item.id,
                domain: item.domain,
                action,
                owner_id: owner ? Number(owner) : null,
            };
        }),
    packages: props.packages
        .filter((item) => isNew(packageChoices[item.slug], item.kept))
        .map((item) => ({
            slug: item.slug,
            action: packageChoices[item.slug],
        })),
}));
const total = computed(
    () =>
        chosen.value.accounts.length +
        chosen.value.websites.length +
        chosen.value.packages.length,
);
const withoutPlan = computed(() =>
    chosen.value.accounts.some(
        (item) =>
            item.action === 'bill' && (!item.plan_id || !item.next_due_at),
    ),
);

const websitesOf = (userId: number) =>
    props.websites
        .filter((item) => item.owner_id === userId)
        .map((item) => item.domain);

const summary = computed(() => {
    const email = (id: number | null) =>
        id === null ? '' : (accountById.value.get(id)?.email ?? '');
    const kept: string[] = [];
    const removed: string[] = [];

    for (const item of chosen.value.accounts) {
        if (item.action === 'remove') {
            const sites = websitesOf(item.user_id);
            removed.push(
                `Account ${item.email}${sites.length ? `, with ${sites.join(', ')}` : ''}`,
            );
        } else if (item.action === 'bill') {
            const price = prices.value.find(
                (option) => option.value === accountChoices[item.user_id].price,
            );
            kept.push(
                `Account ${item.email}: ${price?.label}, next invoice due ${formatDate(item.next_due_at)}`,
            );
        } else {
            kept.push(`Account ${item.email}, without invoices`);
        }
    }

    for (const item of chosen.value.websites) {
        const aliases =
            props.websites.find((site) => site.id === item.id)?.aliases ?? [];

        if (item.action === 'remove') {
            removed.push(`Website ${[item.domain, ...aliases].join(', ')}`);
        } else {
            kept.push(
                `Website ${item.domain}${item.action === 'give' ? `, to ${email(item.owner_id)}` : ''}`,
            );
        }
    }

    for (const item of chosen.value.packages) {
        (item.action === 'remove' ? removed : kept).push(
            `Package ${props.packages.find((row) => row.slug === item.slug)?.name}`,
        );
    }

    return { kept, removed };
});

const dialog = ref(false);
const confirmed = ref(false);
const form = useForm({});
const errors = computed(() => [
    ...new Set(Object.values(page.props.errors as Record<string, string>)),
]);

const review = () => {
    confirmed.value = false;
    dialog.value = true;
};
const save = () =>
    form
        .transform(() => ({ ...chosen.value, confirmed: confirmed.value }))
        .post(store.url(props.server.id), {
            preserveScroll: true,
            onFinish: () => (dialog.value = false),
        });

const control =
    'rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 disabled:opacity-60 dark:bg-input/30';
const row = 'flex flex-wrap items-center justify-between gap-3 p-4';
</script>

<template>
    <Head :title="`Sync ${server.name}`" />

    <div
        class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="`Sync ${server.name}`"
            description="What is on the panel now. Choose what you keep and what you remove; nothing changes until you confirm."
        >
            <Button variant="outline" as-child>
                <Link :href="ServerController.show(server.id)"
                    >Back to server</Link
                >
            </Button>
        </PageHeader>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg border border-red-500/30 bg-red-500/5 p-4 text-sm wrap-anywhere"
        >
            The panel could not be read. {{ error }}
        </p>
        <InputError
            v-for="message in errors"
            :key="message"
            role="alert"
            :message="message"
        />
        <div
            v-if="problems.length"
            role="alert"
            class="rounded-lg border border-red-500/30 bg-red-500/5 p-4 text-sm"
        >
            <p class="font-medium">These did not work</p>
            <ul class="mt-1 list-disc space-y-1 pl-5 wrap-anywhere">
                <li v-for="problem in problems" :key="problem">
                    {{ problem }}
                </li>
            </ul>
        </div>

        <template v-if="!error">
            <SyncSection
                title="Accounts"
                description="Users of the panel. Its administrators are not in this list."
                empty="The panel has no customer accounts."
                :count="accounts.length"
            >
                <li v-for="item in accounts" :key="item.user_id" :class="row">
                    <div class="min-w-0 flex-1 basis-60 wrap-anywhere">
                        <span class="font-medium">{{ item.email }}</span>
                        <div class="text-xs text-muted-foreground">
                            {{ item.name
                            }}<template v-if="item.role === 'reseller'"
                                >, reseller</template
                            >, {{ item.websites }}
                            {{ item.websites === 1 ? 'website' : 'websites' }}
                            <template v-if="item.status === 'suspended'"
                                >, suspended</template
                            >
                            <template v-if="item.status === 'closed'"
                                >, closed, deleted after
                                {{ formatDate(item.delete_after) }}</template
                            >
                        </div>
                    </div>
                    <Link
                        v-if="item.service_id"
                        :href="showService(item.service_id)"
                        class="underline-offset-4 hover:underline"
                        ><StatusPill tone="green">In billing</StatusPill></Link
                    >
                    <div
                        v-else
                        class="flex flex-wrap items-center justify-end gap-2"
                    >
                        <template
                            v-if="
                                accountChoices[item.user_id].action === 'bill'
                            "
                        >
                            <select
                                v-model="accountChoices[item.user_id].price"
                                :class="control"
                                :aria-label="`Plan of ${item.email}`"
                            >
                                <option value="">Choose a plan</option>
                                <option
                                    v-for="price in prices"
                                    :key="price.value"
                                    :value="price.value"
                                >
                                    {{ price.label }}
                                </option>
                            </select>
                            <label class="flex items-center gap-2">
                                Paid until
                                <input
                                    v-model="
                                        accountChoices[item.user_id].next_due_at
                                    "
                                    type="date"
                                    :class="control"
                                />
                            </label>
                        </template>
                        <select
                            v-model="accountChoices[item.user_id].action"
                            :class="control"
                            :aria-label="`What to do with ${item.email}`"
                        >
                            <option value="">Decide later</option>
                            <option value="bill" :disabled="!prices.length">
                                Keep and bill
                            </option>
                            <option
                                value="keep"
                                :disabled="item.status === 'closed'"
                            >
                                Keep without invoices
                            </option>
                            <option
                                value="remove"
                                :disabled="item.status === 'closed'"
                            >
                                Remove
                            </option>
                        </select>
                    </div>
                </li>
            </SyncSection>
            <p
                v-if="accounts.length && !prices.length"
                class="text-sm text-muted-foreground"
            >
                To bill an account, first give a plan its own limits and choose
                this server there.
            </p>

            <SyncSection
                title="Websites"
                description="Subdomains and aliases go with their website. A website you give to an account takes its databases, DNS records and mail along."
                empty="The panel has no websites."
                :count="websites.length"
            >
                <li v-for="item in websites" :key="item.id" :class="row">
                    <div class="min-w-0 flex-1 basis-60 wrap-anywhere">
                        <span class="font-medium">{{ item.domain }}</span>
                        <div class="text-xs text-muted-foreground">
                            {{
                                item.owner_id === null
                                    ? 'No owner'
                                    : (accountById.get(item.owner_id)?.email ??
                                      'An administrator')
                            }}<template v-if="item.type === 'alias'"
                                >, alias without a website</template
                            ><template v-if="item.type === 'sub'"
                                >, subdomain</template
                            ><template v-if="item.aliases.length"
                                >, also {{ item.aliases.join(', ') }}</template
                            >
                        </div>
                    </div>
                    <StatusPill v-if="item.protected" tone="gray"
                        >Runs the panel or billing</StatusPill
                    >
                    <select
                        v-else
                        v-model="websiteChoices[item.id]"
                        :class="[control, 'max-w-full']"
                        :aria-label="`What to do with ${item.domain}`"
                    >
                        <option value="">Decide later</option>
                        <option value="keep">Keep as it is</option>
                        <template v-if="item.type === 'main'">
                            <option
                                v-for="account in accounts.filter(
                                    (user) =>
                                        user.role === 'general' &&
                                        user.status === 'active' &&
                                        user.user_id !== item.owner_id,
                                )"
                                :key="account.user_id"
                                :value="`give:${account.user_id}`"
                            >
                                Keep, give to {{ account.email }}
                            </option>
                        </template>
                        <option value="remove">Remove</option>
                    </select>
                </li>
            </SyncSection>

            <SyncSection
                title="Packages"
                description="A package that a plan sells, or that accounts have, cannot be removed."
                empty="The panel has no packages. A plan with its own limits is sent there when you save it."
                :count="packages.length"
            >
                <li v-for="item in packages" :key="item.slug" :class="row">
                    <div class="min-w-0 flex-1 basis-60 wrap-anywhere">
                        <span class="font-medium">{{ item.name }}</span>
                        <div class="text-xs text-muted-foreground">
                            {{ item.slug }}, {{ item.accounts }}
                            {{ item.accounts === 1 ? 'account' : 'accounts' }}
                        </div>
                    </div>
                    <StatusPill v-if="item.sold_as" tone="green"
                        >Sold as {{ item.sold_as }}</StatusPill
                    >
                    <select
                        v-else
                        v-model="packageChoices[item.slug]"
                        :class="control"
                        :aria-label="`What to do with ${item.name}`"
                    >
                        <option value="">Decide later</option>
                        <option value="keep">Keep</option>
                        <option value="remove" :disabled="item.accounts > 0">
                            Remove
                        </option>
                    </select>
                </li>
            </SyncSection>

            <SyncSection
                v-if="missing.length"
                title="In billing, but not on the panel"
                description="These services have no account on this server. Open one to terminate it or to see what happened."
                empty=""
                :count="missing.length"
            >
                <li v-for="item in missing" :key="item.id" :class="row">
                    <Link
                        :href="showService(item.id)"
                        class="font-medium wrap-anywhere underline-offset-4 hover:underline"
                        >{{ item.plan_name }}, {{ item.email }}</Link
                    >
                </li>
            </SyncSection>

            <div
                class="sticky bottom-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 shadow-lg"
            >
                <p class="text-sm text-muted-foreground" aria-live="polite">
                    <template v-if="withoutPlan"
                        >Choose a plan and a date for each account you
                        bill.</template
                    >
                    <template v-else-if="total > at_once"
                        >{{ total }} chosen; at most {{ at_once }} at a
                        time.</template
                    >
                    <template v-else>{{ total }} chosen</template>
                </p>
                <Button
                    :disabled="!total || total > at_once || withoutPlan"
                    @click="review"
                    >Review and confirm</Button
                >
            </div>
        </template>
    </div>

    <Dialog v-model:open="dialog">
        <DialogContent class="max-h-[85vh] overflow-y-auto">
            <DialogTitle>Confirm the sync</DialogTitle>
            <DialogDescription
                >This is done on {{ server.name }} now.</DialogDescription
            >
            <div v-if="summary.kept.length" class="text-sm">
                <p class="font-medium">Keep</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 wrap-anywhere">
                    <li v-for="line in summary.kept" :key="line">
                        {{ line }}
                    </li>
                </ul>
            </div>
            <div
                v-if="summary.removed.length"
                class="rounded-lg border border-red-500/30 bg-red-500/5 p-3 text-sm"
            >
                <p class="font-medium">Remove</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 wrap-anywhere">
                    <li v-for="line in summary.removed" :key="line">
                        {{ line }}
                    </li>
                </ul>
                <p class="mt-3 text-muted-foreground">
                    Accounts close now and are deleted after 30 days. Websites
                    go offline and to the trash of the panel. Packages are
                    deleted at once.
                </p>
                <label class="mt-3 flex items-start gap-2">
                    <input
                        v-model="confirmed"
                        type="checkbox"
                        class="mt-0.5 size-4"
                    />
                    I do not need these any more.
                </label>
            </div>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary" type="button">Cancel</Button>
                </DialogClose>
                <Button
                    :variant="
                        summary.removed.length ? 'destructive' : 'default'
                    "
                    :disabled="
                        form.processing ||
                        (summary.removed.length > 0 && !confirmed)
                    "
                    @click="save"
                >
                    <Spinner v-if="form.processing" />
                    Confirm
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
