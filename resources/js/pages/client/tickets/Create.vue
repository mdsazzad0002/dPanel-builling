<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/tickets';

defineProps<{
    services: { id: number; plan_name: string; hostname: string | null }[];
    /** Chosen already, when they come from the page of their hosting. */
    service_id: number | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My tickets', href: index() }] },
});

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head title="Open a ticket" />

    <div class="mx-auto w-full max-w-3xl px-4 py-6 sm:px-6 lg:py-8">
        <Heading
            title="Open a ticket"
            description="We answer here, and you get an email when we do"
        />
        <Form
            v-bind="store.form()"
            class="grid gap-5 rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="subject">Subject</Label>
                <Input id="subject" name="subject" required maxlength="150" />
                <InputError :message="errors.subject" />
            </div>
            <div v-if="services.length" class="grid gap-2">
                <Label for="service_id">About (optional)</Label>
                <select id="service_id" name="service_id" :class="control">
                    <option value="">No hosting in particular</option>
                    <option
                        v-for="service in services"
                        :key="service.id"
                        :value="service.id"
                        :selected="service.id === service_id"
                    >
                        {{
                            [service.plan_name, service.hostname]
                                .filter(Boolean)
                                .join(', ')
                        }}
                    </option>
                </select>
                <InputError :message="errors.service_id" />
            </div>
            <div class="grid gap-2">
                <Label for="message">Message</Label>
                <textarea
                    id="message"
                    name="message"
                    rows="8"
                    required
                    maxlength="10000"
                    :class="control"
                ></textarea>
                <p class="text-sm text-muted-foreground">
                    Never send a password here. We do not need it.
                </p>
                <InputError :message="errors.message" />
            </div>
            <div class="flex justify-end gap-2">
                <Button variant="outline" as-child
                    ><Link :href="index()">Cancel</Link></Button
                >
                <Button type="submit" :disabled="processing">Send</Button>
            </div>
        </Form>
    </div>
</template>
