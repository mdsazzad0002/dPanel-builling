<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Cpu, Disc3, Network, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import IpAddressController from '@/actions/App/Http/Controllers/Admin/IpAddressController';
import VpsPackageController from '@/actions/App/Http/Controllers/Admin/VpsPackageController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatStorage } from '@/lib/format';
import type { ServerPackage } from '@/types/plan';
import type { IpAddressRow, OsTemplate } from '@/types/server';

const props = defineProps<{
    serverId: number;
    packages: ServerPackage[];
    ipAddresses: IpAddressRow[];
    templates: OsTemplate[];
}>();

/** The package in the dialog: null to add one. */
const editing = ref<ServerPackage | null>(null);
const dialogOpen = ref(false);

function openPackage(item: ServerPackage | null): void {
    editing.value = item;
    dialogOpen.value = true;
}

const freeCount = () =>
    props.ipAddresses.filter((address) => address.service_id === null).length;

const fields = [
    { name: 'cpu_cores', label: 'CPU cores', min: 1, unit: '' },
    { name: 'memory_mb', label: 'Memory (MB)', min: 256, unit: '' },
    { name: 'disk_gb', label: 'Disk (GB)', min: 1, unit: '' },
    {
        name: 'bandwidth_gb',
        label: 'Traffic a month (GB, 0 = unlimited)',
        min: 0,
        unit: '',
    },
] as const;

function current(name: (typeof fields)[number]['name']): number | undefined {
    const item = editing.value;

    if (!item) {
        return undefined;
    }

    return name === 'disk_gb'
        ? Math.round(item.storage_mb / 1024)
        : (item[name] ?? undefined);
}
</script>

<template>
    <div class="space-y-8">
        <!-- Packages -->
        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="flex items-center gap-2 font-semibold">
                        <Cpu class="size-4 text-primary" aria-hidden="true" />
                        VPS packages
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        What a plan gives. Choose one of these as the package of
                        a VPS plan.
                    </p>
                </div>
                <Button size="sm" @click="openPackage(null)">
                    <Plus /> Add package
                </Button>
            </div>
            <div
                v-if="packages.length"
                class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-muted/50">
                        <tr>
                            <th class="p-3">Package</th>
                            <th class="p-3">CPU</th>
                            <th class="p-3">Memory</th>
                            <th class="p-3">Disk</th>
                            <th class="p-3">Traffic</th>
                            <th class="p-3">
                                <span class="sr-only">Change</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in packages"
                            :key="item.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3">
                                <span class="font-medium">{{ item.name }}</span>
                                <span
                                    class="block font-mono text-xs text-muted-foreground"
                                    >{{ item.slug }}</span
                                >
                            </td>
                            <td class="p-3">{{ item.cpu_cores }} vCPU</td>
                            <td class="p-3">
                                {{ formatStorage(item.memory_mb ?? 0) }}
                            </td>
                            <td class="p-3">
                                {{ formatStorage(item.storage_mb) }}
                            </td>
                            <td class="p-3">
                                {{
                                    item.bandwidth_gb
                                        ? `${item.bandwidth_gb} GB`
                                        : 'Unlimited'
                                }}
                            </td>
                            <td class="p-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="`Edit ${item.name}`"
                                        @click="openPackage(item)"
                                    >
                                        <Pencil />
                                    </Button>
                                    <Form
                                        v-if="!item.in_use"
                                        v-bind="
                                            VpsPackageController.destroy.form([
                                                serverId,
                                                item.id,
                                            ])
                                        "
                                        v-slot="{ processing }"
                                    >
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            size="icon-sm"
                                            :disabled="processing"
                                            :aria-label="`Remove ${item.name}`"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </Form>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="rounded-2xl border border-dashed bg-card/50 p-6 text-center text-sm text-muted-foreground"
            >
                No packages yet. Add one, such as 2 vCPU, 2048 MB and 40 GB.
            </p>
        </section>

        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogTitle>{{
                    editing ? `Edit ${editing.name}` : 'Add a VPS package'
                }}</DialogTitle>
                <DialogDescription>
                    A change reaches running servers when their plan changes.
                    Disks only grow.
                </DialogDescription>
                <Form
                    :key="editing?.id ?? 'new'"
                    v-bind="
                        editing
                            ? VpsPackageController.update.form([
                                  serverId,
                                  editing.id,
                              ])
                            : VpsPackageController.store.form(serverId)
                    "
                    class="grid gap-4 sm:grid-cols-2"
                    v-slot="{ errors, processing }"
                    @success="dialogOpen = false"
                >
                    <div class="grid gap-2">
                        <Label for="pkg-name">Name</Label>
                        <Input
                            id="pkg-name"
                            name="name"
                            required
                            :default-value="editing?.name"
                            placeholder="VPS 2 GB"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="pkg-slug">Short name</Label>
                        <Input
                            id="pkg-slug"
                            name="slug"
                            required
                            :default-value="editing?.slug"
                            placeholder="vps-2gb"
                            class="font-mono"
                        />
                        <InputError :message="errors.slug" />
                    </div>
                    <div
                        v-for="field in fields"
                        :key="field.name"
                        class="grid gap-2"
                    >
                        <Label :for="`pkg-${field.name}`">{{
                            field.label
                        }}</Label>
                        <Input
                            :id="`pkg-${field.name}`"
                            :name="field.name"
                            type="number"
                            :min="field.min"
                            required
                            :default-value="current(field.name)"
                        />
                        <InputError :message="errors[field.name]" />
                    </div>
                    <div class="flex justify-end gap-2 sm:col-span-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="processing"
                            >Save</Button
                        >
                    </div>
                </Form>
            </DialogContent>
        </Dialog>

        <!-- IP pool -->
        <section>
            <div class="mb-3">
                <h3 class="flex items-center gap-2 font-semibold">
                    <Network class="size-4 text-primary" aria-hidden="true" />
                    IP pool
                    <Badge variant="outline"
                        >{{ freeCount() }} of
                        {{ ipAddresses.length }} free</Badge
                    >
                </h3>
                <p class="text-sm text-muted-foreground">
                    Each new VPS gets one free address. Without a free one, its
                    plans cannot be ordered.
                </p>
            </div>
            <Form
                v-bind="IpAddressController.store.form(serverId)"
                class="grid gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:grid-cols-[1fr_6rem_10rem_auto] sm:items-start"
                :reset-on-success="['addresses']"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-1.5">
                    <Label for="ip-addresses">Addresses</Label>
                    <Input
                        id="ip-addresses"
                        name="addresses"
                        required
                        placeholder="203.0.113.10-203.0.113.50"
                    />
                    <InputError :message="errors.addresses" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="ip-prefix">Prefix</Label>
                    <Input
                        id="ip-prefix"
                        name="prefix"
                        type="number"
                        min="1"
                        max="128"
                        required
                        default-value="24"
                    />
                    <InputError :message="errors.prefix" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="ip-gateway">Gateway</Label>
                    <Input
                        id="ip-gateway"
                        name="gateway"
                        required
                        placeholder="203.0.113.1"
                    />
                    <InputError :message="errors.gateway" />
                </div>
                <Button type="submit" class="sm:mt-6" :disabled="processing"
                    ><Plus /> Add</Button
                >
                <p class="text-xs text-muted-foreground sm:col-span-4">
                    Single addresses or IPv4 ranges, separated by spaces or
                    commas. At most 1024 at a time.
                </p>
            </Form>
            <div
                v-if="ipAddresses.length"
                class="mt-3 max-h-96 overflow-auto rounded-2xl border bg-card shadow-sm"
            >
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 border-b bg-muted">
                        <tr>
                            <th class="p-3">Address</th>
                            <th class="p-3">Gateway</th>
                            <th class="p-3">Used by</th>
                            <th class="p-3">
                                <span class="sr-only">Remove</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="address in ipAddresses"
                            :key="address.id"
                            class="border-b last:border-0"
                        >
                            <td class="p-3 font-mono">
                                {{ address.address }}/{{ address.prefix }}
                            </td>
                            <td class="p-3 font-mono text-muted-foreground">
                                {{ address.gateway }}
                            </td>
                            <td class="p-3">
                                <span
                                    v-if="address.customer"
                                    class="font-medium"
                                    >{{ address.customer }}</span
                                >
                                <span v-else class="text-muted-foreground"
                                    >Free</span
                                >
                            </td>
                            <td class="p-3 text-right">
                                <Form
                                    v-if="address.service_id === null"
                                    v-bind="
                                        IpAddressController.destroy.form([
                                            serverId,
                                            address.id,
                                        ])
                                    "
                                    v-slot="{ processing }"
                                >
                                    <Button
                                        type="submit"
                                        variant="ghost"
                                        size="icon-sm"
                                        :disabled="processing"
                                        :aria-label="`Remove ${address.address}`"
                                    >
                                        <Trash2 />
                                    </Button>
                                </Form>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Templates -->
        <section>
            <h3 class="mb-3 flex items-center gap-2 font-semibold">
                <Disc3 class="size-4 text-primary" aria-hidden="true" />
                Operating systems
            </h3>
            <ul class="flex flex-wrap gap-2">
                <li
                    v-for="template in templates"
                    :key="template.key"
                    class="rounded-xl border bg-card px-3 py-2 text-sm shadow-sm"
                >
                    <span class="font-medium">{{ template.name }}</span>
                    <span class="ml-2 font-mono text-xs text-muted-foreground"
                        >VM {{ template.vmid }}</span
                    >
                </li>
            </ul>
            <p class="mt-2 text-sm text-muted-foreground">
                Each is a cloud-init template on the node. Change the list under
                Edit.
            </p>
        </section>
    </div>
</template>
