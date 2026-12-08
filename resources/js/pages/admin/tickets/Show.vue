<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import TicketReplies from '@/components/TicketReplies.vue';
import TicketStatusBadge from '@/components/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show as showCustomer } from '@/routes/admin/customers';
import { show as showService } from '@/routes/admin/services';
import { assign, close, index, reply } from '@/routes/admin/tickets';
import type { ServiceStatus } from '@/types/service';
import type { TicketReply, TicketRow } from '@/types/ticket';

defineProps<{
    ticket: TicketRow & { assigned_to: number | null };
    customer: { id: number; name: string; email: string };
    service: { id: number; plan_name: string; status: ServiceStatus } | null;
    replies: TicketReply[];
    staff: { id: number; name: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All tickets', href: index() }] },
});

const page = usePage();
const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="`Ticket #${ticket.id}`" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="ticket.subject"
            :description="`Ticket #${ticket.id}, ${customer.name}, ${customer.email}`"
        >
            <template #status
                ><TicketStatusBadge :status="ticket.status"
            /></template>
            <Button
                v-if="page.props.auth.user.role === 'admin'"
                variant="outline"
                as-child
                ><Link :href="showCustomer(customer.id)">Customer</Link></Button
            >
            <Form
                v-if="ticket.status !== 'closed'"
                v-bind="close.form(ticket.id)"
                v-slot="{ processing }"
                ><Button type="submit" variant="outline" :disabled="processing"
                    >Close without an answer</Button
                ></Form
            >
        </PageHeader>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="min-w-0 space-y-6">
                <TicketReplies :replies="replies" />
                <Form
                    v-bind="reply.form(ticket.id)"
                    class="grid gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:p-5"
                    reset-on-success
                    :options="{ preserveScroll: true }"
                    v-slot="{ errors, processing }"
                >
                    <Label for="message">Your answer</Label>
                    <textarea
                        id="message"
                        name="message"
                        rows="7"
                        required
                        maxlength="10000"
                        :class="control"
                    ></textarea>
                    <InputError :message="errors.message" />
                    <div class="flex flex-wrap items-center justify-end gap-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="close"
                                value="1"
                                class="size-4 accent-primary"
                            />
                            Close the ticket
                        </label>
                        <Button type="submit" :disabled="processing"
                            >Send answer</Button
                        >
                    </div>
                </Form>
            </div>
            <div class="min-w-0 space-y-6">
                <section
                    v-if="service"
                    class="space-y-2 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-5"
                >
                    <h2 class="font-medium">About</h2>
                    <p class="flex flex-wrap items-center gap-2">
                        <Link
                            v-if="page.props.auth.user.role === 'admin'"
                            :href="showService(service.id)"
                            class="font-medium underline underline-offset-4"
                            >{{ service.plan_name }}</Link
                        >
                        <template v-else>{{ service.plan_name }}</template>
                        <ServiceStatusBadge :status="service.status" />
                    </p>
                </section>
                <Form
                    :key="ticket.assigned_to ?? 0"
                    v-bind="assign.form(ticket.id)"
                    class="grid gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-5"
                    :options="{ preserveScroll: true }"
                    v-slot="{ errors, processing }"
                >
                    <Label for="assigned_to">Assigned to</Label>
                    <select
                        id="assigned_to"
                        name="assigned_to"
                        :class="control"
                    >
                        <option value="">Nobody</option>
                        <option
                            v-for="person in staff"
                            :key="person.id"
                            :value="person.id"
                            :selected="person.id === ticket.assigned_to"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                    <InputError :message="errors.assigned_to" />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                        >Save</Button
                    >
                </Form>
            </div>
        </div>
    </div>
</template>
