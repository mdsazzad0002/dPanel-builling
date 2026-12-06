<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { cancel, send, verify } from '@/routes/phone';

defineOptions({
    layout: {
        title: 'Phone verification',
        description: 'We send a code by SMS to check your number.',
    },
});

defineProps<{ phone: string | null; pendingPhone: string | null }>();
</script>

<template>
    <Head title="Phone verification" />

    <template v-if="pendingPhone">
        <Form
            v-bind="verify.form()"
            class="grid gap-4"
            reset-on-error
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="code">Code sent to {{ pendingPhone }}</Label>
                <Input
                    id="code"
                    name="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    required
                    v-focus
                    placeholder="123456"
                />
                <InputError :message="errors.code" />
            </div>
            <Button type="submit" :disabled="processing">
                <Spinner v-if="processing" />
                Verify
            </Button>
        </Form>
        <Form
            v-bind="send.form()"
            class="grid gap-2"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="phone" :value="pendingPhone" />
            <Button type="submit" variant="secondary" :disabled="processing"
                >Send a new code</Button
            >
            <InputError :message="errors.phone" />
        </Form>
        <TextLink :href="cancel()" as="button" class="mx-auto text-sm"
            >Use another number</TextLink
        >
    </template>

    <Form
        v-else
        v-bind="send.form()"
        class="grid gap-4"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="phone">Phone number with country code</Label>
            <Input
                id="phone"
                name="phone"
                type="tel"
                autocomplete="tel"
                required
                v-focus
                :default-value="phone ?? undefined"
                placeholder="+8801712345678"
            />
            <InputError :message="errors.phone" />
        </div>
        <Button type="submit" :disabled="processing">
            <Spinner v-if="processing" />
            Send code
        </Button>
    </Form>

    <TextLink :href="logout()" as="button" class="mx-auto text-sm"
        >Log out</TextLink
    >
</template>
