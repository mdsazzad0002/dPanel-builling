<script setup lang="ts">
import { Deferred, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import UsageMeter from '@/components/UsageMeter.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { show as showService } from '@/routes/admin/services';
import type { AccountUsage, ServerUsage } from '@/types/usage';

/** On a page with the deferred prop `usage`. Who is nearest to a limit comes first. */
const props = defineProps<{ usage?: ServerUsage | null }>();

const highest = (account: AccountUsage) =>
    Math.max(0, ...account.resources.map((row) => row.percent ?? 0));
const accounts = computed(() =>
    [...(props.usage?.accounts ?? [])].sort((a, b) => highest(b) - highest(a)),
);
</script>

<template>
    <p v-if="usage === null" class="text-sm text-muted-foreground">
        This server is not active, so it is not asked.
    </p>
    <Deferred v-else data="usage">
        <template #fallback><Skeleton class="h-40 w-full" /></template>
        <p
            v-if="usage?.error"
            role="alert"
            class="rounded-lg border border-red-500/30 bg-red-500/5 p-4 text-sm wrap-anywhere"
        >
            {{ usage.error }}
        </p>
        <p
            v-else-if="!accounts.length"
            class="rounded-2xl border bg-card p-10 text-center text-sm text-muted-foreground shadow-sm"
        >
            No customer of this billing system has an account on the panel.
        </p>
        <ul v-else class="space-y-4">
            <li
                v-for="account in accounts"
                :key="account.service_id"
                class="rounded-2xl border bg-card p-4 shadow-sm"
            >
                <Link
                    :href="showService(account.service_id)"
                    class="font-medium wrap-anywhere underline-offset-4 hover:underline"
                    >{{ account.email }}, {{ account.plan_name }}</Link
                >
                <div
                    class="mt-3 grid gap-x-8 gap-y-3 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <UsageMeter
                        v-for="row in account.resources"
                        :key="row.key"
                        :row="row"
                    />
                </div>
            </li>
        </ul>
    </Deferred>
</template>
