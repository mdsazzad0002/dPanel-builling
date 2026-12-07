<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import InputError from '@/components/InputError.vue';
import InvoiceDocument from '@/components/InvoiceDocument.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cycleLabels, formatDateTime, formatMoney } from '@/lib/format';
import { show as showCustomer } from '@/routes/admin/customers';
import { show as showDomain } from '@/routes/admin/domains';
import { cancel, index, pdf } from '@/routes/admin/invoices';
import { store as recordPayment } from '@/routes/admin/invoices/payments';
import { approve, reject } from '@/routes/admin/payments';
import type { InvoiceDetails, PaymentStatus } from '@/types/billing';

defineProps<{
    invoice: InvoiceDetails;
    customer_id: number;
    coupon: string | null;
    order_items: {
        id: number;
        plan_name: string;
        package_slug: string;
        cycle: string;
        server: string | null;
    }[];
    domain_orders: {
        id: number;
        domain_id: number | null;
        action: string;
        name: string;
        years: number;
        registrar: string;
    }[];
    payments: {
        id: number;
        gateway: string;
        gateway_name: string;
        status: PaymentStatus;
        amount: number;
        amount_input: string;
        currency: string;
        reference: string;
        transaction_id: string | null;
        customer_reference: string | null;
        note: string | null;
        created_at: string;
    }[];
    balance_input: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All invoices', href: index() }] },
});

const page = usePage();
const paymentTones: Record<PaymentStatus, Tone> = {
    pending: 'gray',
    review: 'amber',
    completed: 'green',
    failed: 'red',
};
const statusLabels: Record<PaymentStatus, string> = {
    pending: 'Not finished',
    review: 'To check',
    completed: 'Received',
    failed: 'Failed',
};
</script>

<template>
    <Head :title="`Invoice ${invoice.number}`" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="`Invoice ${invoice.number}`"
            :description="
                [
                    invoice.client.name,
                    invoice.client.email,
                    invoice.client.phone,
                ]
                    .filter(Boolean)
                    .join(', ')
            "
        >
            <template #status
                ><InvoiceStatusBadge :invoice="invoice"
            /></template>
            <Button variant="outline" as-child
                ><Link :href="showCustomer(customer_id)">Customer</Link></Button
            >
            <Button variant="outline" as-child
                ><a :href="pdf(invoice.id).url">Download PDF</a></Button
            >
            <Form
                v-if="invoice.status === 'unpaid'"
                v-bind="cancel.form(invoice.id)"
                v-slot="{ processing }"
                ><Button
                    type="submit"
                    variant="outline"
                    class="text-destructive hover:text-destructive dark:text-red-400"
                    :disabled="processing"
                    >Cancel invoice</Button
                ></Form
            >
        </PageHeader>
        <InputError :message="page.props.errors.payment" />
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="min-w-0 space-y-6">
                <InvoiceDocument :invoice="invoice" />
                <section
                    v-if="order_items.length || domain_orders.length"
                    class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                >
                    <h2 class="mb-3 font-medium">Order</h2>
                    <p v-for="item in order_items" :key="item.id">
                        {{ item.plan_name }} ({{ item.package_slug }}),
                        {{ cycleLabels[item.cycle] }}, on
                        {{ item.server ?? 'a server that was removed' }}
                    </p>
                    <p
                        v-for="item in domain_orders"
                        :key="item.id"
                        class="wrap-anywhere"
                    >
                        {{ item.action }} of
                        <Link
                            v-if="item.domain_id"
                            :href="showDomain(item.domain_id)"
                            class="font-medium underline underline-offset-4"
                            >{{ item.name }}</Link
                        >
                        <template v-else>{{ item.name }}</template>,
                        {{ item.years }}
                        {{ item.years === 1 ? 'year' : 'years' }}, registrar:
                        {{ item.registrar }}
                    </p>
                    <p v-if="coupon">Coupon: {{ coupon }}</p>
                </section>
            </div>
            <div class="min-w-0 space-y-6">
                <section
                    class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                >
                    <h2 class="mb-3 font-medium">Payments</h2>
                    <p v-if="!payments.length" class="text-muted-foreground">
                        No payments yet.
                    </p>
                    <div
                        v-for="payment in payments"
                        :key="payment.id"
                        class="space-y-2 border-b py-3 last:border-0"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span
                                >{{ payment.gateway_name }},
                                {{ formatDateTime(payment.created_at) }}</span
                            >
                            <span class="flex items-center gap-2">
                                {{
                                    formatMoney(
                                        payment.amount,
                                        payment.currency,
                                    )
                                }}
                                <StatusPill
                                    :tone="paymentTones[payment.status]"
                                    >{{
                                        statusLabels[payment.status]
                                    }}</StatusPill
                                >
                            </span>
                        </div>
                        <p class="break-all text-muted-foreground">
                            Reference {{ payment.reference
                            }}<template
                                v-if="
                                    payment.transaction_id ||
                                    payment.customer_reference
                                "
                                >, transaction
                                {{
                                    payment.transaction_id ??
                                    payment.customer_reference
                                }}</template
                            >
                        </p>
                        <p v-if="payment.note">{{ payment.note }}</p>

                        <div
                            v-if="payment.status === 'review'"
                            class="space-y-4 pt-2"
                        >
                            <Form
                                v-bind="approve.form(payment.id)"
                                class="grid gap-2"
                                v-slot="{ errors, processing }"
                            >
                                <div
                                    v-if="payment.gateway === 'manual'"
                                    class="grid gap-1"
                                >
                                    <Label :for="`amount-${payment.id}`"
                                        >Amount received</Label
                                    >
                                    <Input
                                        :id="`amount-${payment.id}`"
                                        name="amount"
                                        inputmode="decimal"
                                        :default-value="payment.amount_input"
                                    />
                                    <InputError :message="errors.amount" />
                                </div>
                                <Button type="submit" :disabled="processing"
                                    >Approve</Button
                                >
                            </Form>
                            <Form
                                v-bind="reject.form(payment.id)"
                                class="grid gap-2"
                                v-slot="{ processing }"
                            >
                                <div class="grid gap-1">
                                    <Label :for="`note-${payment.id}`"
                                        >Reason, sent to the customer</Label
                                    >
                                    <Input
                                        :id="`note-${payment.id}`"
                                        name="note"
                                        maxlength="500"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    :disabled="processing"
                                    >Reject</Button
                                >
                            </Form>
                        </div>
                    </div>
                </section>
                <section
                    v-if="
                        invoice.balance &&
                        !payments.some((payment) => payment.status === 'review')
                    "
                    class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
                >
                    <h2 class="mb-3 font-medium">
                        Record a payment you received
                    </h2>
                    <Form
                        :key="balance_input"
                        v-bind="recordPayment.form(invoice.id)"
                        class="grid gap-4"
                        v-slot="{ errors, processing }"
                    >
                        <div class="grid content-start gap-2">
                            <Label for="amount"
                                >Amount ({{ invoice.currency }})</Label
                            >
                            <Input
                                id="amount"
                                name="amount"
                                required
                                inputmode="decimal"
                                :default-value="balance_input"
                            />
                            <InputError :message="errors.amount" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="transaction_id"
                                >Transaction (optional)</Label
                            >
                            <Input
                                id="transaction_id"
                                name="transaction_id"
                                maxlength="100"
                            />
                            <InputError :message="errors.transaction_id" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="note">Note (optional)</Label>
                            <Input id="note" name="note" maxlength="500" />
                            <InputError :message="errors.note" />
                        </div>
                        <Button
                            type="submit"
                            class="w-full"
                            :disabled="processing"
                            >Record payment</Button
                        >
                    </Form>
                </section>
            </div>
        </div>
    </div>
</template>
