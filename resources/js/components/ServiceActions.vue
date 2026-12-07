<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import {
    ArrowUpCircle,
    EllipsisVertical,
    ExternalLink,
    ListTree,
    ReceiptText,
    Settings2,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { login, show } from '@/routes/services';
import { index as dnsIndex } from '@/routes/services/dns';
import type { CustomerServiceRow } from '@/types/service';

defineProps<{ service: CustomerServiceRow }>();
</script>

<template>
    <div class="flex items-center justify-end gap-1">
        <Form
            v-if="service.has_panel"
            v-bind="login.form(service.id)"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                size="sm"
                variant="outline"
                :disabled="processing"
                :aria-label="`Log in to the control panel of ${service.plan_name}`"
            >
                <Spinner v-if="processing" />
                <ExternalLink v-else aria-hidden="true" />
                Log in
            </Button>
        </Form>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    size="icon"
                    variant="ghost"
                    class="size-8"
                    :aria-label="`More for ${service.plan_name}`"
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="min-w-44">
                <DropdownMenuItem as-child>
                    <Link :href="show(service.id)"
                        ><Settings2 aria-hidden="true" /> Manage</Link
                    >
                </DropdownMenuItem>
                <DropdownMenuItem v-if="service.has_panel" as-child>
                    <Link :href="dnsIndex(service.id)"
                        ><ListTree aria-hidden="true" /> DNS records</Link
                    >
                </DropdownMenuItem>
                <DropdownMenuItem v-if="service.status === 'active'" as-child>
                    <Link
                        :href="show(service.id, { query: { tab: 'upgrade' } })"
                        ><ArrowUpCircle aria-hidden="true" /> Upgrade</Link
                    >
                </DropdownMenuItem>
                <DropdownMenuItem as-child>
                    <Link
                        :href="show(service.id, { query: { tab: 'invoices' } })"
                        ><ReceiptText aria-hidden="true" /> Invoices</Link
                    >
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
