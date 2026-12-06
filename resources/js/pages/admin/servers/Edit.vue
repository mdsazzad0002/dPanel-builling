<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show } from '@/routes/admin/servers';
import type { RouteFormDefinition } from '@/wayfinder';

const props = defineProps<{
    server: {
        id: number;
        name: string;
        url: string;
        client_id: string;
        verify_tls: boolean;
        is_active: boolean;
        max_accounts: number | null;
        has_api_token: boolean;
    } | null;
    hostname: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

// Bound, because vue-tsc misreads a literal https:// in the template.
const exampleUrl = 'https://panel.example.com:2083';
const title = props.server ? `Edit ${props.server.name}` : 'Add server';
const action: RouteFormDefinition<'post'> = props.server
    ? ServerController.update.form(props.server.id)
    : ServerController.store.form();
</script>

<template>
    <Head :title="title" />

    <div class="max-w-2xl px-4 py-6">
        <Heading
            :title="title"
            :description="`On the dPanel server, run integrations/whmcs/configure.sh with --allowed-domain ${hostname} and the IP address of this billing server.`"
        />

        <Form
            v-bind="action"
            class="space-y-6"
            :reset-on-error="['secret', 'api_token']"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    name="name"
                    :default-value="server?.name"
                    required
                    placeholder="Dhaka 1"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="url">Panel address</Label>
                <Input
                    id="url"
                    name="url"
                    type="url"
                    :default-value="server?.url"
                    required
                    :placeholder="exampleUrl"
                />
                <InputError :message="errors.url" />
            </div>

            <div class="grid gap-2">
                <Label for="client_id">Client ID</Label>
                <Input
                    id="client_id"
                    name="client_id"
                    :default-value="server?.client_id"
                    required
                    autocomplete="off"
                />
                <p class="text-sm text-muted-foreground">
                    WHMCS_API_CLIENT_ID on the dPanel server.
                </p>
                <InputError :message="errors.client_id" />
            </div>

            <div class="grid gap-2">
                <Label for="secret">Secret</Label>
                <Input
                    id="secret"
                    name="secret"
                    type="password"
                    :required="!server"
                    autocomplete="new-password"
                    :placeholder="
                        server ? 'Leave empty to keep the current one' : ''
                    "
                />
                <p class="text-sm text-muted-foreground">
                    WHMCS_API_SECRET on the dPanel server.
                </p>
                <InputError :message="errors.secret" />
            </div>

            <div class="grid gap-2">
                <Label for="api_token">API token (optional)</Label>
                <Input
                    id="api_token"
                    name="api_token"
                    type="password"
                    autocomplete="new-password"
                    :placeholder="
                        server?.has_api_token
                            ? 'Leave empty to keep the current one'
                            : 'dp-api-…'
                    "
                />
                <p class="text-sm text-muted-foreground">
                    Needs the health:read scope to show CPU, memory, disk and
                    services.
                </p>
                <InputError :message="errors.api_token" />
            </div>

            <div class="grid gap-2">
                <Label for="max_accounts">Most accounts (optional)</Label>
                <Input
                    id="max_accounts"
                    name="max_accounts"
                    type="number"
                    min="1"
                    :default-value="server?.max_accounts ?? undefined"
                />
                <InputError :message="errors.max_accounts" />
            </div>

            <div class="space-y-3">
                <Label class="flex items-center gap-2" for="is_active">
                    <Checkbox
                        id="is_active"
                        name="is_active"
                        :default-value="server?.is_active ?? true"
                    />
                    Check this server every 5 minutes
                </Label>
                <Label class="flex items-center gap-2" for="verify_tls">
                    <Checkbox
                        id="verify_tls"
                        name="verify_tls"
                        :default-value="server?.verify_tls ?? true"
                    />
                    Verify the TLS certificate
                </Label>
                <p class="text-sm text-muted-foreground">
                    Turn verification off only for a self-signed certificate on
                    a network you trust.
                </p>
            </div>

            <div class="flex gap-2">
                <Button type="submit" :disabled="processing">{{
                    processing ? 'Saving and checking…' : 'Save'
                }}</Button>
                <Button variant="outline" as-child>
                    <Link :href="server ? show(server.id) : index()"
                        >Cancel</Link
                    >
                </Button>
            </div>
        </Form>
    </div>
</template>
