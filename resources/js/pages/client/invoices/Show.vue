<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import InvoiceDocument from '@/components/InvoiceDocument.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatMoney } from '@/lib/format';
import {
    cancel,
    claim,
    credit as payWithCredit,
    index,
    pay,
    pdf,
} from '@/routes/invoices';
import type { InvoiceDetails, PaymentStatus } from '@/types/billing';

const props = defineProps<{
    invoice: InvoiceDetails;
    payments: {
        id: number;
        gateway: string;
        status: PaymentStatus;
        amount: number;
        refunded: number;
        transaction_id: string | null;
        created_at: string;
    }[];
    /** In the currency of the invoice. */
    credit: number;
    gateways: { key: string; name: string }[];
    manual_instructions: string | null;
    result: string | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Invoices', href: index() }] },
});

const page = usePage();
const inReview = computed(() =>
    props.payments.some((payment) => payment.status === 'review'),
);
// The address bar may say anything; the invoice itself decides what is true.
const message = computed(() => {
    if (inReview.value) {
        return 'We are checking your payment. You will get an email.';
    }

    if (props.invoice.status !== 'unpaid') {
        return null;
    }

    switch (props.result) {
        case 'pending':
            return 'The payment is not confirmed yet. This page shows it as soon as it is. Please do not pay twice.';
        case 'failed':
            return 'The payment did not succeed. You can try again.';
        case 'cancelled':
            return 'You stopped the payment. You can try again.';
        default:
            return null;
    }
});
</script>

<template>
    <Head :title="`Invoice ${invoice.number}`" />

    <div class="max-w-4xl space-y-6 px-4 py-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Heading :title="`Invoice ${invoice.number}`" />
                <InvoiceStatusBadge :invoice="invoice" />
            </div>
            <div class="flex gap-2">
                <Button variant="outline" as-child>
                    <a
                        :href="pdf.url(invoice.id, { query: { print: 1 } })"
                        target="_blank"
                        rel="noopener"
                        >Print</a
                    >
                </Button>
                <Button variant="outline" as-child>
                    <a :href="pdf(invoice.id).url">Download PDF</a>
                </Button>
            </div>
        </div>

        <p
            v-if="message"
            role="status"
            class="rounded-lg border border-amber-600/30 bg-amber-600/10 p-4 text-sm"
        >
            {{ message }}
        </p>
        <InputError :message="page.props.errors.payment" />

        <InvoiceDocument :invoice="invoice" />

        <section
            v-if="invoice.balance && !inReview"
            class="space-y-4 rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
        >
            <h2 class="font-medium">
                Pay {{ formatMoney(invoice.balance, invoice.currency) }}
            </h2>
            <Form
                v-if="credit"
                v-bind="payWithCredit.form(invoice.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing"
                    >Use
                    {{
                        formatMoney(
                            Math.min(credit, invoice.balance),
                            invoice.currency,
                        )
                    }}
                    of your credit</Button
                >
            </Form>
            <p
                v-if="!gateways.length && manual_instructions === null"
                class="text-sm text-muted-foreground"
            >
                Online payment is not possible right now. Please contact us.
            </p>
            <div v-if="gateways.length" class="flex flex-wrap gap-2">
                <Form
                    v-for="gateway in gateways"
                    :key="gateway.key"
                    v-bind="
                        pay.form({ invoice: invoice.id, gateway: gateway.key })
                    "
                    v-slot="{ processing }"
                >
                    <Button type="submit" :disabled="processing">{{
                        gateway.name
                    }}</Button>
                </Form>
            </div>
            <div
                v-if="manual_instructions !== null"
                class="space-y-3 text-sm"
                :class="{ 'border-t pt-4': gateways.length }"
            >
                <h3 class="font-medium">Send the money yourself</h3>
                <p class="whitespace-pre-line">{{ manual_instructions }}</p>
                <Form
                    v-bind="claim.form(invoice.id)"
                    class="grid max-w-sm gap-2"
                    v-slot="{ errors, processing }"
                >
                    <Label for="transaction">Transaction ID</Label>
                    <div class="flex gap-2">
                        <Input
                            id="transaction"
                            name="transaction"
                            required
                            maxlength="100"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing"
                            >I have paid</Button
                        >
                    </div>
                    <InputError :message="errors.transaction" />
                </Form>
            </div>
        </section>

        <section
            v-if="payments.length"
            class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
        >
            <h2 class="mb-3 font-medium">Payments</h2>
            <ul class="space-y-2 text-sm">
                <li
                    v-for="payment in payments"
                    :key="payment.id"
                    class="flex flex-wrap justify-between gap-2"
                >
                    <span class="min-w-0 break-all"
                        >{{ formatDateTime(payment.created_at) }}
                        <span class="text-muted-foreground">{{
                            payment.gateway === 'credit'
                                ? 'From your credit'
                                : payment.transaction_id
                        }}</span></span
                    >
                    <span
                        >{{ formatMoney(payment.amount, invoice.currency) }}
                        <span v-if="payment.status === 'review'"
                            >(being checked)</span
                        ><span v-if="payment.refunded">
                            ({{
                                formatMoney(payment.refunded, invoice.currency)
                            }}
                            refunded)</span
                        ></span
                    >
                </li>
            </ul>
        </section>

        <Form
            v-if="invoice.status === 'unpaid' && !payments.length"
            v-bind="cancel.form(invoice.id)"
            v-slot="{ processing }"
        >
            <Button type="submit" variant="ghost" :disabled="processing"
                >Cancel this order</Button
            >
        </Form>
    </div>
</template>
