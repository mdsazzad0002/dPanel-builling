<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormSection from '@/components/admin/FormSection.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/admin/login-settings';

type Provider = 'google' | 'facebook';

const props = defineProps<{
    switches: {
        require_email_verification: boolean;
        require_phone_verification: boolean;
        login_link_enabled: boolean;
        google_enabled: boolean;
        facebook_enabled: boolean;
    };
    texts: {
        google_client_id: string;
        facebook_client_id: string;
        sms_driver: string;
        twilio_sid: string;
        twilio_from: string;
        sms_http_url: string;
        sms_http_method: string;
        sms_http_success: string;
    };
    saved: {
        google_client_secret: boolean;
        facebook_client_secret: boolean;
        twilio_token: boolean;
        sms_http_params: boolean;
    };
    callbacks: Record<Provider, string>;
    mailIsReal: boolean;
    canLogSms: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: edit() }] },
});

const form = useForm({
    ...props.switches,
    ...props.texts,
    sms_http_method: props.texts.sms_http_method || 'POST',
    google_client_secret: '',
    facebook_client_secret: '',
    twilio_token: '',
    sms_http_params: '',
});

const providers: {
    key: Provider;
    label: string;
    id: string;
    secret: string;
}[] = [
    {
        key: 'google',
        label: 'Google',
        id: 'Client ID',
        secret: 'Client secret',
    },
    {
        key: 'facebook',
        label: 'Facebook',
        id: 'App ID',
        secret: 'App secret',
    },
];

const selectClass =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs dark:bg-input/30';

const saving = computed(() => form.processing);

const submit = () =>
    form.submit(update(), {
        preserveScroll: true,
        onSuccess: () =>
            form.reset(
                'google_client_secret',
                'facebook_client_secret',
                'twilio_token',
                'sms_http_params',
            ),
    });
</script>

<template>
    <Head title="Login & verification" />

    <form class="space-y-6" @submit.prevent="submit">
        <FormSection
            title="Link by email"
            description="Another way in, next to the password. Not for administrators and staff."
        >
            <label class="flex items-start gap-3 text-sm">
                <input
                    v-model="form.login_link_enabled"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-primary"
                />
                <span>
                    Customers can log in with a link that we email them
                    <span class="block text-muted-foreground">
                        It works once, for 15 minutes. Two-factor authentication
                        is still asked.
                    </span>
                    <span
                        v-if="!mailIsReal"
                        class="block text-amber-700 dark:text-amber-400"
                    >
                        Mail is not set up on this server (MAIL_MAILER), so the
                        links would not arrive.
                    </span>
                </span>
            </label>
        </FormSection>
        <FormSection
            title="Verification"
            description="Also for existing customers, the next time they open their account. Administrators are never asked."
        >
            <label class="flex items-start gap-3 text-sm">
                <input
                    v-model="form.require_email_verification"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-primary"
                />
                <span>
                    Customers must verify their email
                    <span
                        v-if="!mailIsReal"
                        class="block text-amber-700 dark:text-amber-400"
                    >
                        Mail is not set up on this server (MAIL_MAILER), so the
                        links would not arrive and customers could not get in.
                    </span>
                </span>
            </label>
            <InputError :message="form.errors.require_email_verification" />
            <label class="flex items-start gap-3 text-sm">
                <input
                    v-model="form.require_phone_verification"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-primary"
                />
                <span>
                    Customers must verify their phone
                    <span class="block text-muted-foreground">
                        Needs an SMS gateway, below.
                    </span>
                </span>
            </label>
            <InputError :message="form.errors.require_phone_verification" />
        </FormSection>
        <FormSection
            v-for="provider in providers"
            :key="provider.key"
            :title="`${provider.label} login`"
            :description="`Customers log in with their ${provider.label} account.`"
        >
            <label class="flex items-center gap-3 text-sm">
                <input
                    v-model="form[`${provider.key}_enabled`]"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                Customers can log in with {{ provider.label }}
            </label>
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="grid content-start gap-2">
                    <Label :for="`${provider.key}_client_id`">{{
                        provider.id
                    }}</Label>
                    <Input
                        :id="`${provider.key}_client_id`"
                        v-model="form[`${provider.key}_client_id`]"
                        autocomplete="off"
                    />
                    <InputError
                        :message="form.errors[`${provider.key}_client_id`]"
                    />
                </div>
                <div class="grid content-start gap-2">
                    <Label :for="`${provider.key}_client_secret`">{{
                        provider.secret
                    }}</Label>
                    <Input
                        :id="`${provider.key}_client_secret`"
                        v-model="form[`${provider.key}_client_secret`]"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="
                            saved[`${provider.key}_client_secret`]
                                ? 'Saved. Leave empty to keep it.'
                                : ''
                        "
                    />
                    <InputError
                        :message="form.errors[`${provider.key}_client_secret`]"
                    />
                </div>
            </div>

            <p class="text-sm break-all text-muted-foreground">
                Redirect URL to enter at {{ provider.label }}:
                <code class="select-all">{{ callbacks[provider.key] }}</code>
            </p>
        </FormSection>
        <FormSection
            title="SMS gateway"
            description="Sends the code when a customer verifies their phone."
        >
            <div class="grid gap-2">
                <Label for="sms_driver">Gateway</Label>
                <select
                    id="sms_driver"
                    v-model="form.sms_driver"
                    :class="selectClass"
                >
                    <option value="">None</option>
                    <option value="twilio">Twilio</option>
                    <option value="http">Any gateway with an HTTP API</option>
                    <option v-if="canLogSms" value="log">
                        Log file (development only)
                    </option>
                </select>
                <InputError :message="form.errors.sms_driver" />
            </div>

            <template v-if="form.sms_driver === 'twilio'">
                <div class="grid gap-2">
                    <Label for="twilio_sid">Account SID</Label>
                    <Input id="twilio_sid" v-model="form.twilio_sid" />
                    <InputError :message="form.errors.twilio_sid" />
                </div>
                <div class="grid gap-2">
                    <Label for="twilio_token">Auth token</Label>
                    <Input
                        id="twilio_token"
                        v-model="form.twilio_token"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="
                            saved.twilio_token
                                ? 'Saved. Leave empty to keep it.'
                                : ''
                        "
                    />
                    <InputError :message="form.errors.twilio_token" />
                </div>
                <div class="grid gap-2">
                    <Label for="twilio_from">Sender number or name</Label>
                    <Input id="twilio_from" v-model="form.twilio_from" />
                    <InputError :message="form.errors.twilio_from" />
                </div>
            </template>

            <template v-if="form.sms_driver === 'http'">
                <div class="grid gap-2">
                    <Label for="sms_http_url">API URL</Label>
                    <Input
                        id="sms_http_url"
                        v-model="form.sms_http_url"
                        type="url"
                        placeholder="https://sms.example.com/api/send"
                    />
                    <InputError :message="form.errors.sms_http_url" />
                </div>
                <div class="grid gap-2">
                    <Label for="sms_http_method">Method</Label>
                    <select
                        id="sms_http_method"
                        v-model="form.sms_http_method"
                        :class="selectClass"
                    >
                        <option>POST</option>
                        <option>GET</option>
                    </select>
                    <InputError :message="form.errors.sms_http_method" />
                </div>
                <div class="grid gap-2">
                    <Label for="sms_http_params">Parameters</Label>
                    <Input
                        id="sms_http_params"
                        v-model="form.sms_http_params"
                        autocomplete="off"
                        :placeholder="
                            saved.sms_http_params
                                ? 'Saved. Leave empty to keep them.'
                                : 'api_key=KEY&to={digits}&text={message}'
                        "
                    />
                    <p class="text-sm text-muted-foreground">
                        {phone} is +8801712345678, {digits} is 8801712345678,
                        {message} is the text.
                    </p>
                    <InputError :message="form.errors.sms_http_params" />
                </div>
                <div class="grid gap-2">
                    <Label for="sms_http_success"
                        >Text in a successful answer (optional)</Label
                    >
                    <Input
                        id="sms_http_success"
                        v-model="form.sms_http_success"
                    />
                    <InputError :message="form.errors.sms_http_success" />
                </div>
            </template>
            <p class="text-sm text-muted-foreground">
                After saving, test it with your own number on your own Profile
                page.
            </p>
        </FormSection>
        <div class="flex justify-end">
            <Button type="submit" :disabled="saving">Save</Button>
        </div>
    </form>
</template>
