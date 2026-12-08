<script setup lang="ts">
import { Deferred } from '@inertiajs/vue3';
import UsageMeter from '@/components/UsageMeter.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTime } from '@/lib/format';
import type { ServiceUsage } from '@/types/usage';

/** On a page with the deferred prop `usage`. */
defineProps<{ usage?: ServiceUsage | null }>();
</script>

<template>
    <section
        v-if="usage !== null"
        class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6"
    >
        <h2 class="mb-4 font-medium">Used now</h2>
        <Deferred data="usage">
            <template #fallback><Skeleton class="h-24 w-full" /></template>
            <p v-if="!usage?.account" class="text-sm text-muted-foreground">
                The control panel gave no figures. Try again later.
            </p>
            <template v-else>
                <div class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <UsageMeter
                        v-for="row in usage.account.resources"
                        :key="row.key"
                        :row="row"
                    />
                </div>
                <p
                    v-if="usage.account.sampled_at"
                    class="mt-4 text-xs text-muted-foreground"
                >
                    Last measured {{ formatDateTime(usage.account.sampled_at) }}
                </p>
            </template>
        </Deferred>
    </section>
</template>
