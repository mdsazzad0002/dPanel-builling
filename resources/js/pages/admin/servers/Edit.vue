<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Cpu, Server as ServerIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import Heading from '@/components/Heading.vue';
import FormSection from '@/components/admin/FormSection.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show } from '@/routes/admin/servers';
import type { ServerType } from '@/types/server';
import type { RouteFormDefinition } from '@/wayfinder';

const props = defineProps<{
    server: {
        id: number;
        name: string;
        type: ServerType;
        url: string;
        client_id: string;
        verify_tls: boolean;
        is_active: boolean;
        max_accounts: number | null;
        has_api_token: boolean;
        node: string | null;
        storage: string | null;
        disk: string | null;
        nameservers: string | null;
        templates: string;
    } | null;
    hostname: string;
    types: { value: ServerType; label: string }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Servers', href: index() }] },
});

// Bound, because vue-tsc misreads a literal https:// in the template.
const exampleUrl = {
    dpanel: 'https://panel.example.com:2083',
    proxmox: 'https://pve.example.com:8006',
};
const title = props.server ? `Edit ${props.server.name}` : 'Add server';
const action: RouteFormDefinition<'post'> = props.server
    ? ServerController.update.form(props.server.id)
    : ServerController.store.form();

// Chosen once: services depend on it.
const type = ref<ServerType>(props.server?.type ?? 'dpanel');
const isProxmox = computed(() => type.value === 'proxmox');
const typeIcons = { dpanel: ServerIcon, proxmox: Cpu };
const typeHelp = {
    dpanel: 'Shared hosting accounts',
    proxmox: 'Virtual servers (VPS)',
};
const textarea =
    'w-full rounded-lg border border-input bg-card px-3 py-2 font-mono text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            :title="title"
            :description="
                isProxmox
                    ? 'A Proxmox VE node that makes virtual servers from cloud-init templates.'
                    : `On the dPanel server, run integrations/whmcs/configure.sh with --allowed-domain ${hostname} and the IP address of this billing server.`
            "
        />
        <Form
            v-bind="action"
            class="space-y-6"
            :reset-on-error="['secret', 'api_token']"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Server"
                description="Where it is, and how much may be on it."
            >
                <fieldset v-if="!server" class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">
                        Kind of server
                    </legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="item in types"
                            :key="item.value"
                            class="flex cursor-pointer items-center gap-3 rounded-2xl border bg-card p-4 shadow-sm transition-colors has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-4 has-focus-visible:ring-ring/20"
                        >
                            <input
                                v-model="type"
                                type="radio"
                                name="type"
                                :value="item.value"
                                class="sr-only"
                            />
                            <span
                                class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                            >
                                <component
                                    :is="typeIcons[item.value]"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span>
                                <span class="block font-semibold">{{
                                    item.label
                                }}</span>
                                <span class="text-sm text-muted-foreground">{{
                                    typeHelp[item.value]
                                }}</span>
                            </span>
                        </label>
                    </div>
                    <InputError :message="errors.type" />
                </fieldset>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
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
                    <div class="grid content-start gap-2">
                        <Label for="max_accounts">{{
                            isProxmox
                                ? 'Most virtual servers (optional)'
                                : 'Most accounts (optional)'
                        }}</Label>
                        <Input
                            id="max_accounts"
                            name="max_accounts"
                            type="number"
                            min="1"
                            :default-value="server?.max_accounts ?? undefined"
                        />
                        <InputError :message="errors.max_accounts" />
                    </div>
                </div>
                <div class="grid content-start gap-2">
                    <Label for="url">{{
                        isProxmox ? 'Proxmox address' : 'Panel address'
                    }}</Label>
                    <Input
                        id="url"
                        name="url"
                        type="url"
                        :default-value="server?.url"
                        required
                        :placeholder="exampleUrl[type]"
                    />
                    <InputError :message="errors.url" />
                </div>
            </FormSection>
            <FormSection
                title="Connection"
                description="How this panel logs in to it."
            >
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="client_id">{{
                            isProxmox ? 'API token ID' : 'Client ID'
                        }}</Label>
                        <Input
                            id="client_id"
                            name="client_id"
                            :default-value="server?.client_id"
                            required
                            autocomplete="off"
                            :placeholder="isProxmox ? 'billing@pve!vps' : ''"
                        />
                        <p class="text-sm text-muted-foreground">
                            {{
                                isProxmox
                                    ? 'Datacenter → Permissions → API Tokens. The user needs PVEVMAdmin on /vms, PVEDatastoreUser on the storage and Sys.Audit on the node.'
                                    : 'WHMCS_API_CLIENT_ID on the dPanel server.'
                            }}
                        </p>
                        <InputError :message="errors.client_id" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="secret">{{
                            isProxmox ? 'API token secret' : 'Secret'
                        }}</Label>
                        <Input
                            id="secret"
                            name="secret"
                            type="password"
                            :required="!server"
                            autocomplete="new-password"
                            :placeholder="
                                server
                                    ? 'Leave empty to keep the current one'
                                    : ''
                            "
                        />
                        <p
                            v-if="!isProxmox"
                            class="text-sm text-muted-foreground"
                        >
                            WHMCS_API_SECRET on the dPanel server.
                        </p>
                        <InputError :message="errors.secret" />
                    </div>
                </div>
                <div v-if="!isProxmox" class="grid gap-2">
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
                        Make it as a dPanel administrator. It needs health:read
                        to show CPU, memory, disk and services. To move hosting
                        between servers it needs websites:read and, on the old
                        server, migration:read; on the new one, migration:write.
                        Mail and DNS records are copied only when both servers
                        have a dPanel that can do that.
                    </p>
                    <InputError :message="errors.api_token" />
                </div>
                <div class="space-y-2">
                    <Label class="flex items-center gap-2" for="verify_tls">
                        <Checkbox
                            :key="type"
                            id="verify_tls"
                            name="verify_tls"
                            :default-value="server?.verify_tls ?? !isProxmox"
                        />
                        Verify the TLS certificate
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        {{
                            isProxmox
                                ? 'Proxmox comes with a self-signed certificate. Leave this off unless you installed a real one.'
                                : 'Turn verification off only for a self-signed certificate on a network you trust.'
                        }}
                    </p>
                </div>
            </FormSection>
            <FormSection
                v-if="isProxmox"
                title="Virtual servers"
                description="What new ones are made from."
            >
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="node">Node</Label>
                        <Input
                            id="node"
                            name="node"
                            required
                            :default-value="server?.node ?? undefined"
                            placeholder="pve"
                        />
                        <InputError :message="errors.node" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="storage">Storage (optional)</Label>
                        <Input
                            id="storage"
                            name="storage"
                            :default-value="server?.storage ?? undefined"
                            placeholder="local-lvm"
                        />
                        <InputError :message="errors.storage" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="disk">System disk</Label>
                        <Input
                            id="disk"
                            name="disk"
                            :default-value="server?.disk ?? undefined"
                            placeholder="scsi0"
                        />
                        <InputError :message="errors.disk" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="templates">Operating systems</Label>
                    <textarea
                        id="templates"
                        name="templates"
                        rows="4"
                        required
                        :class="textarea"
                        :value="server?.templates"
                        placeholder="Ubuntu 24.04 = 9000&#10;Debian 12 = 9001"
                    />
                    <p class="text-sm text-muted-foreground">
                        One a line: the name customers see, = and the VM ID of a
                        cloud-init template with a cloud-init drive.
                    </p>
                    <InputError
                        :message="
                            errors.templates ??
                            Object.entries(errors).find(([key]) =>
                                key.startsWith('templates.'),
                            )?.[1]
                        "
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="nameservers">DNS servers for new VPS</Label>
                    <Input
                        id="nameservers"
                        name="nameservers"
                        :default-value="server?.nameservers ?? undefined"
                        placeholder="1.1.1.1 8.8.8.8"
                    />
                    <InputError :message="errors.nameservers" />
                </div>
            </FormSection>
            <FormSection
                title="Monitoring"
                description="You get an email when it goes down."
            >
                <Label class="flex items-center gap-2" for="is_active">
                    <Checkbox
                        id="is_active"
                        name="is_active"
                        :default-value="server?.is_active ?? true"
                    />
                    Check this server every 5 minutes
                </Label>
            </FormSection>
            <div class="flex justify-end gap-2">
                <Button variant="outline" as-child
                    ><Link :href="server ? show(server.id) : index()"
                        >Cancel</Link
                    ></Button
                >
                <Button type="submit" :disabled="processing">{{
                    processing ? 'Saving and checking…' : 'Save'
                }}</Button>
            </div>
        </Form>
    </div>
</template>
