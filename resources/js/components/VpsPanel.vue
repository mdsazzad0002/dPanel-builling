<script setup lang="ts">
import { Deferred, Form } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    Eye,
    EyeOff,
    Power,
    PowerOff,
    RotateCw,
    Terminal,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { power } from '@/routes/services';
import type { VpsDetails, VpsState } from '@/types/service';

const props = defineProps<{
    serviceId: number;
    isActive: boolean;
    vps: VpsDetails;
    state: VpsState | null | undefined;
}>();

const showPassword = ref(false);
const copied = ref<string | null>(null);

async function copy(label: string, text: string): Promise<void> {
    await navigator.clipboard.writeText(text);
    copied.value = label;
    setTimeout(() => (copied.value = null), 1500);
}

const ssh = computed(() =>
    props.vps.ip_address
        ? `ssh ${props.vps.username}@${props.vps.ip_address}`
        : null,
);

const isRunning = computed(() => props.state?.status === 'running');

function uptime(seconds: number): string {
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    return days
        ? `${days}d ${hours}h`
        : hours
          ? `${hours}h ${minutes}m`
          : `${minutes}m`;
}

const meters = computed(() => {
    const state = props.state;

    if (!state) {
        return [];
    }

    return [
        {
            label: 'CPU',
            value: `${state.cpu_percent}%`,
            percent: state.cpu_percent,
        },
        {
            label: 'Memory',
            value: `${state.memory_used_mb} / ${state.memory_total_mb} MB`,
            percent: state.memory_total_mb
                ? (state.memory_used_mb / state.memory_total_mb) * 100
                : 0,
        },
    ];
});

const rows = computed(() => [
    { label: 'IP address', value: props.vps.ip_address },
    { label: 'Server name', value: props.vps.hostname },
    { label: 'Operating system', value: props.vps.os },
    { label: 'User', value: props.vps.username },
]);
</script>

<template>
    <section
        class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        aria-labelledby="vps-title"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-4 border-b bg-muted/30 px-5 py-4 sm:px-6"
        >
            <div class="flex items-center gap-3">
                <h2 id="vps-title" class="font-semibold">Your server</h2>
                <Deferred v-if="isActive" data="vps_state">
                    <template #fallback>
                        <Skeleton class="h-6 w-20 rounded-full" />
                    </template>
                    <span
                        v-if="state"
                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-current/20 ring-inset"
                        :class="
                            isRunning
                                ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <span
                            class="size-1.5 rounded-full bg-current"
                            :class="{ 'animate-pulse': isRunning }"
                            aria-hidden="true"
                        />
                        {{ isRunning ? 'Running' : 'Stopped' }}
                        <template v-if="isRunning && state.uptime">
                            · up {{ uptime(state.uptime) }}</template
                        >
                    </span>
                    <span v-else class="text-sm text-muted-foreground"
                        >Status unavailable right now</span
                    >
                </Deferred>
            </div>

            <div v-if="isActive" class="flex flex-wrap gap-2">
                <Form
                    v-for="action in isRunning
                        ? [
                              {
                                  name: 'reboot',
                                  label: 'Restart',
                                  icon: RotateCw,
                              },
                              {
                                  name: 'shutdown',
                                  label: 'Shut down',
                                  icon: PowerOff,
                              },
                          ]
                        : [{ name: 'start', label: 'Start', icon: Power }]"
                    :key="action.name"
                    v-bind="power.form(serviceId)"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <input type="hidden" name="action" :value="action.name" />
                    <Button
                        type="submit"
                        size="sm"
                        :variant="
                            action.name === 'start' ? 'default' : 'outline'
                        "
                        :disabled="processing || state === undefined"
                    >
                        <component :is="action.icon" aria-hidden="true" />
                        {{ action.label }}
                    </Button>
                </Form>
                <Form
                    v-if="isRunning"
                    v-bind="power.form(serviceId)"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <input type="hidden" name="action" value="stop" />
                    <Button
                        type="submit"
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        :disabled="processing"
                        title="Turns it off at once, like pulling the plug"
                    >
                        Force off
                    </Button>
                </Form>
            </div>
        </div>

        <div class="grid gap-6 p-5 sm:p-6 lg:grid-cols-[1fr_18rem]">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div v-for="row in rows" :key="row.label">
                    <dt class="text-sm text-muted-foreground">
                        {{ row.label }}
                    </dt>
                    <dd class="mt-1 flex items-center gap-2 font-medium">
                        <span class="font-mono break-all">{{
                            row.value ?? '–'
                        }}</span>
                        <button
                            v-if="row.value && row.label === 'IP address'"
                            type="button"
                            class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="`Copy the ${row.label}`"
                            @click="copy(row.label, row.value)"
                        >
                            <Check v-if="copied === row.label" class="size-4" />
                            <Copy v-else class="size-4" />
                        </button>
                    </dd>
                </div>
                <div v-if="vps.root_password" class="sm:col-span-2">
                    <dt class="text-sm text-muted-foreground">Root password</dt>
                    <dd class="mt-1 flex items-center gap-2">
                        <span
                            class="rounded-lg bg-muted px-3 py-1.5 font-mono text-sm break-all"
                            >{{
                                showPassword
                                    ? vps.root_password
                                    : '••••••••••••••••'
                            }}</span
                        >
                        <button
                            type="button"
                            class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            :aria-label="
                                showPassword
                                    ? 'Hide the password'
                                    : 'Show the password'
                            "
                            @click="showPassword = !showPassword"
                        >
                            <EyeOff v-if="showPassword" class="size-4" />
                            <Eye v-else class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            aria-label="Copy the password"
                            @click="copy('password', vps.root_password)"
                        >
                            <Check
                                v-if="copied === 'password'"
                                class="size-4"
                            />
                            <Copy v-else class="size-4" />
                        </button>
                    </dd>
                    <p class="mt-1.5 text-xs text-muted-foreground">
                        Change it after your first login with
                        <code class="font-mono">passwd</code>.
                    </p>
                </div>
                <div v-if="ssh && isActive" class="sm:col-span-2">
                    <dt class="text-sm text-muted-foreground">Connect</dt>
                    <dd
                        class="mt-1 flex items-center gap-2 rounded-xl bg-neutral-950 px-4 py-3 font-mono text-sm text-emerald-300"
                    >
                        <Terminal
                            class="size-4 shrink-0 text-neutral-500"
                            aria-hidden="true"
                        />
                        <span class="flex-1 break-all">{{ ssh }}</span>
                        <button
                            type="button"
                            class="rounded p-1 text-neutral-400 hover:text-white"
                            aria-label="Copy the command"
                            @click="copy('ssh', ssh)"
                        >
                            <Check v-if="copied === 'ssh'" class="size-4" />
                            <Copy v-else class="size-4" />
                        </button>
                    </dd>
                </div>
            </dl>

            <div v-if="isActive" class="space-y-4">
                <Deferred data="vps_state">
                    <template #fallback>
                        <div class="space-y-4">
                            <Skeleton class="h-12 w-full" />
                            <Skeleton class="h-12 w-full" />
                        </div>
                    </template>
                    <div
                        v-for="meter in meters"
                        :key="meter.label"
                        class="rounded-xl border p-3"
                    >
                        <div class="flex justify-between text-sm">
                            <span class="text-muted-foreground">{{
                                meter.label
                            }}</span>
                            <span class="font-medium tabular-nums">{{
                                meter.value
                            }}</span>
                        </div>
                        <div
                            class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary transition-all"
                                :style="{
                                    width: `${Math.min(100, meter.percent)}%`,
                                }"
                            />
                        </div>
                    </div>
                    <p
                        v-if="state"
                        class="text-xs text-muted-foreground tabular-nums"
                    >
                        Traffic since start: {{ state.net_in_mb }} MB in,
                        {{ state.net_out_mb }} MB out
                    </p>
                </Deferred>
            </div>
        </div>
    </section>
</template>
