<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import TicketReplies from '@/components/TicketReplies.vue';
import TicketStatusBadge from '@/components/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show as showService } from '@/routes/services';
import { close, index, reply } from '@/routes/tickets';
import type { TicketReply, TicketRow } from '@/types/ticket';

defineProps<{
    ticket: TicketRow;
    service: { id: number; plan_name: string } | null;
    replies: TicketReply[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My tickets', href: index() }] },
});
</script>

<template>
    <Head :title="`Ticket #${ticket.id}`" />

    <div class="mx-auto w-full max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:py-8">
        <PageHeader
            :title="ticket.subject"
            :description="`Ticket #${ticket.id}`"
        >
            <template #status
                ><TicketStatusBadge :status="ticket.status" for-customer
            /></template>
            <Form
                v-if="ticket.status !== 'closed'"
                v-bind="close.form(ticket.id)"
                v-slot="{ processing }"
                ><Button type="submit" variant="outline" :disabled="processing"
                    >Close ticket</Button
                ></Form
            >
        </PageHeader>
        <p v-if="service" class="text-sm">
            About
            <Link
                :href="showService(service.id)"
                class="font-medium underline underline-offset-4"
                >{{ service.plan_name }}</Link
            >
        </p>
        <TicketReplies :replies="replies" />
        <Form
            v-bind="reply.form(ticket.id)"
            class="grid gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:p-5"
            reset-on-success
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <Label for="message">{{
                ticket.status === 'closed'
                    ? 'Still a problem? A reply opens the ticket again.'
                    : 'Reply'
            }}</Label>
            <textarea
                id="message"
                name="message"
                rows="5"
                required
                maxlength="10000"
                class="w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
            ></textarea>
            <InputError :message="errors.message" />
            <div class="flex justify-end">
                <Button type="submit" :disabled="processing">Send reply</Button>
            </div>
        </Form>
    </div>
</template>
