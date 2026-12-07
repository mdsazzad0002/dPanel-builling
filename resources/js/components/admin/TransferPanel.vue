<script setup lang="ts">
import { Form, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TransferStatusBadge from '@/components/TransferStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { again, cancel, close, confirm } from '@/routes/admin/transfers';
import type { TransferRow } from '@/types/transfer';

/** The last move of a service to another server, and what the staff can do with it. */
const props = defineProps<{ transfer: TransferRow }>();

const isOpen = computed(() =>
    ['running', 'failed', 'review'].includes(props.transfer.status),
);
const has = (kind: 'dns' | 'mail', status: 'done' | 'skipped') =>
    (props.transfer.sites ?? []).some(
        (site) => site.kind === kind && site.status === status,
    );
const copiedMail = computed(() => has('mail', 'done'));
const dialog = ref<'confirm' | 'cancel' | null>(null);
const closeDialog = () => (dialog.value = null);
const onOpenChange = (open: boolean) => {
    if (!open) {
        closeDialog();
    }
};

const { start, stop } = usePoll(5000, {}, { autoStart: false });
watch(
    () => props.transfer.status === 'running',
    (isRunning) => (isRunning ? start() : stop()),
    { immediate: true },
);

const kindLabels = { website: '', dns: 'DNS records', mail: 'Mail' };
const siteLabels = {
    waiting: 'Waiting',
    packing: 'Being packed on the old server',
    copying: 'Being copied',
    importing: 'Being restored on the new server',
    done: 'Copied',
    skipped: 'Not copied',
};
</script>

<template>
    <section
        v-if="isOpen || transfer.to_close"
        class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
        aria-labelledby="transfer"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="transfer" class="font-medium wrap-anywhere">
                        {{ transfer.from ?? 'Removed server' }} to
                        {{ transfer.to ?? 'removed server' }}
                    </h2>
                    <TransferStatusBadge :status="transfer.status" />
                </div>
                <p class="text-muted-foreground" aria-live="polite">
                    <template v-if="transfer.status === 'running'">
                        The hosting keeps working on the old server. You can
                        leave this page.
                    </template>
                    <template v-else-if="transfer.status === 'failed'">
                        The hosting still works on the old server. Fix the
                        cause, then try again.
                    </template>
                    <template v-else-if="transfer.status === 'review'">
                        The copy is ready. The hosting uses the old server until
                        you confirm.
                    </template>
                    <template v-else>
                        The account on {{ transfer.to_close }} is not used any
                        more, but it could not be closed.
                    </template>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="transfer.status === 'review'"
                    @click="dialog = 'confirm'"
                    >Confirm move</Button
                >
                <Form
                    v-if="['failed', 'review'].includes(transfer.status)"
                    v-bind="again.form(transfer.id)"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        :variant="
                            transfer.status === 'failed' ? 'default' : 'outline'
                        "
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        {{
                            transfer.status === 'failed'
                                ? 'Try again'
                                : 'Copy again'
                        }}
                    </Button>
                </Form>
                <Form
                    v-if="transfer.status === 'review' && copiedMail"
                    v-bind="again.form(transfer.id)"
                    v-slot="{ processing }"
                >
                    <input type="hidden" name="only_mail" value="1" />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Copy new mail
                    </Button>
                </Form>
                <Button
                    v-if="isOpen"
                    variant="outline"
                    @click="dialog = 'cancel'"
                    >Cancel move</Button
                >
                <Form
                    v-if="transfer.to_close"
                    v-bind="close.form(transfer.id)"
                    v-slot="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Close it now
                    </Button>
                </Form>
            </div>
        </div>

        <p
            v-if="transfer.error"
            class="mt-4 rounded-lg border border-red-500/30 bg-red-500/5 p-3 wrap-anywhere"
        >
            {{ transfer.error }}
        </p>

        <template v-if="isOpen">
            <p
                v-if="transfer.sites === null"
                class="mt-4 text-muted-foreground"
            >
                The websites are not looked up yet.
            </p>
            <p
                v-else-if="!transfer.sites.length"
                class="mt-4 rounded-lg border border-amber-500/30 bg-amber-500/5 p-3"
            >
                This account has no websites or DNS zones, so nothing was
                copied. Look in dPanel on the old server whether that is right.
            </p>
            <ul v-else class="mt-4 divide-y border-t">
                <li
                    v-for="site in transfer.sites"
                    :key="`${site.kind} ${site.domain}`"
                    class="py-3 last:pb-0"
                >
                    <div class="flex flex-wrap justify-between gap-x-6 gap-y-1">
                        <span class="wrap-anywhere">
                            <span class="font-medium">{{ site.domain }}</span>
                            <span
                                v-if="kindLabels[site.kind]"
                                class="ml-2 text-muted-foreground"
                                >{{ kindLabels[site.kind] }}</span
                            >
                        </span>
                        <span
                            :class="
                                site.status === 'skipped'
                                    ? 'text-amber-800 dark:text-amber-300'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ siteLabels[site.status] }}
                            <template v-if="site.status === 'copying'"
                                >, {{ site.percent ?? 0 }}%</template
                            >
                        </span>
                    </div>
                    <p
                        v-if="site.note"
                        class="mt-1 wrap-anywhere text-muted-foreground"
                    >
                        {{ site.note }}
                    </p>
                </li>
            </ul>
        </template>
    </section>

    <Dialog :open="dialog === 'confirm'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Confirm the move to {{ transfer.to }}?</DialogTitle>
            <DialogDescription>
                The hosting uses {{ transfer.to }} from now on, and the account
                on {{ transfer.from }} is closed: websites and mail stop there.
                dPanel keeps that data for 30 more days.
            </DialogDescription>
            <Form
                v-bind="confirm.form(transfer.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="closeDialog"
            >
                <ul class="list-disc space-y-1 pl-5 text-sm">
                    <li>The websites work on the new server.</li>
                    <li>
                        Changes since the copy, such as new orders in a shop,
                        are not on it. Copy again if there are any.
                    </li>
                    <li>
                        The domains use the new server: its nameservers, or its
                        address where the DNS is somewhere else.
                    </li>
                    <li v-if="copiedMail">
                        Mail that still came in on the old server is copied too:
                        use Copy new mail after the DNS has changed. Passwords
                        stay the same, but webmail in dPanel opens only after
                        the customer has set the password there once.
                    </li>
                    <li v-if="has('mail', 'skipped') || has('dns', 'skipped')">
                        What could not be copied, as the list says, is on the
                        new server.
                    </li>
                </ul>
                <div class="space-y-2">
                    <Label class="flex items-center gap-2" for="checked">
                        <Checkbox id="checked" name="checked" value="1" />
                        I have checked this
                    </Label>
                    <InputError :message="errors.checked ?? errors.service" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Back</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Confirm move
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'cancel'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Cancel this move?</DialogTitle>
            <DialogDescription>
                The hosting stays on {{ transfer.from }}. The copy on
                {{ transfer.to }} is closed, and dPanel deletes it after 30
                days.
            </DialogDescription>
            <Form
                v-bind="cancel.form(transfer.id)"
                v-slot="{ errors, processing }"
                @success="closeDialog"
            >
                <InputError :message="errors.service" class="mb-4" />
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">Back</Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Cancel move
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
