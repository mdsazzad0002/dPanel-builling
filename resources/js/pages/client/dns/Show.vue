<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ChevronLeft,
    Clock,
    Globe,
    Lock,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as servicesIndex, show as showService } from '@/routes/services';
import { destroy, index, store, update } from '@/routes/services/dns';

type DnsRecord = {
    id: number;
    /** Without the domain; @ is the domain itself. */
    name: string;
    type: string;
    content: string;
    ttl: number;
    priority: number | null;
    disabled: boolean;
    /** Why it cannot be changed. */
    locked: string | null;
};

const props = defineProps<{
    service: { id: number; plan_name: string };
    zone: { id: string; domain: string };
    has_other_zones: boolean;
    records: DnsRecord[];
    types: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Hosting', href: servicesIndex() }] },
});

const tones: Record<string, string> = {
    A: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    AAAA: 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
    CNAME: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
    MX: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    TXT: 'bg-amber-500/10 text-amber-800 dark:text-amber-300',
    SRV: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    CAA: 'bg-teal-500/10 text-teal-700 dark:text-teal-300',
};

const kinds: Record<
    string,
    {
        about: string;
        name: string;
        label: string;
        example: string;
        hint?: string;
    }
> = {
    A: {
        about: 'Points a name to a server (IPv4)',
        name: 'www',
        label: 'IPv4 address',
        example: '192.0.2.10',
    },
    AAAA: {
        about: 'Points a name to a server (IPv6)',
        name: 'www',
        label: 'IPv6 address',
        example: '2001:db8::10',
    },
    CNAME: {
        about: 'Makes a name follow another name',
        name: 'shop',
        label: 'Target',
        example: 'shops.example.com',
        hint: 'A full host name, not an IP address. No other record can have the same name.',
    },
    MX: {
        about: 'Says which server receives your email',
        name: '@',
        label: 'Mail server',
        example: 'mail.example.com',
        hint: 'A full host name, not an IP address.',
    },
    TXT: {
        about: 'Text for checks, such as SPF, DKIM or proof of ownership',
        name: '@',
        label: 'Text',
        example: 'v=spf1 mx ~all',
        hint: 'Paste it on one line. Quotes around it are not needed.',
    },
    NS: {
        about: 'Gives a subdomain to other nameservers',
        name: 'team',
        label: 'Nameserver',
        example: 'ns1.example.com',
        hint: 'A full host name. Only for subdomains, not for the domain itself.',
    },
    SRV: {
        about: 'Says where a service such as calls or chat runs',
        name: '_sip._tcp',
        label: 'Target',
        example: 'sip.example.com',
        hint: 'A full host name, not an IP address.',
    },
    CAA: {
        about: 'Says who may make SSL certificates for a name',
        name: '@',
        label: 'Value',
        example: 'letsencrypt.org',
    },
};

const caaTags: Record<string, string> = {
    issue: 'Certificates from',
    issuewild: 'Wildcard certificates from',
    iodef: 'Report problems to',
    issuemail: 'Email certificates from',
    issuevmc: 'Logo certificates from',
};

const ttlLabel = (seconds: number) => {
    for (const [size, unit] of [
        [86400, 'day'],
        [3600, 'hour'],
        [60, 'minute'],
    ] as const) {
        if (seconds >= size && seconds % size === 0) {
            const count = seconds / size;

            return `${count} ${unit}${count === 1 ? '' : 's'}`;
        }
    }

    return `${seconds} seconds`;
};

const fullName = (name: string) =>
    name === '@' ? props.zone.domain : `${name}.${props.zone.domain}`;

const search = ref('');
const type = ref('');
const open = reactive(new Set<number>());
const isLong = (record: DnsRecord) => record.content.length > 120;

const counts = computed(() => {
    const found = new Map<string, number>();
    props.records.forEach((record) =>
        found.set(record.type, (found.get(record.type) ?? 0) + 1),
    );

    return found;
});
// The type can be gone after its last record was deleted.
const activeType = computed(() =>
    counts.value.has(type.value) ? type.value : '',
);
const shown = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.records.filter(
        (record) =>
            (!activeType.value || record.type === activeType.value) &&
            (!text ||
                `${record.type} ${record.name} ${fullName(record.name)} ${record.content}`
                    .toLowerCase()
                    .includes(text)),
    );
});
const clearFilters = () => {
    search.value = '';
    type.value = '';
};

const form = useForm({
    type: 'A',
    name: '',
    content: '',
    ttl: 3600,
    priority: 10 as number | string,
    /** Errors that belong to no field. */
    dns: undefined as string | undefined,
});
const editing = ref<DnsRecord | null>(null);
const formOpen = ref(false);
const srv = reactive({ weight: '0', port: '' });
const caa = reactive({ flags: '0', tag: 'issue' });
const kind = computed(() => kinds[form.type]);

const ttls = computed(() =>
    [...new Set([300, 1800, 3600, 14400, 43200, 86400, form.ttl])].sort(
        (a, b) => a - b,
    ),
);

const edit = (record: DnsRecord | null) => {
    editing.value = record;
    form.clearErrors();
    form.type =
        record?.type ??
        (props.types.includes(activeType.value) ? activeType.value : 'A');
    form.name = record?.name ?? '';
    form.content = record?.content ?? '';
    form.ttl = Math.min(86400, Math.max(60, record?.ttl ?? 3600));
    form.priority = record?.priority ?? 10;
    Object.assign(srv, { weight: '0', port: '' });
    Object.assign(caa, { flags: '0', tag: 'issue' });

    // These two keep several things in one text; the form has a field for each.
    if (record?.type === 'SRV') {
        const [weight = '', port = '', target = ''] =
            record.content.split(/\s+/);
        Object.assign(srv, { weight, port });
        form.content = target;
    } else if (record?.type === 'CAA') {
        const parts = record.content.match(/^(\d+)\s+(\w+)\s+"?(.*?)"?$/);

        if (parts) {
            Object.assign(caa, { flags: parts[1], tag: parts[2] });
            form.content = parts[3].replace(/\\(["\\])/g, '$1');
        }
    }

    formOpen.value = true;
};

const changeType = () => {
    form.clearErrors();
    form.content = '';
};

const save = () => {
    form.transform(({ dns: _, ...data }) => ({
        ...data,
        content:
            data.content.trim() === ''
                ? ''
                : data.type === 'SRV'
                  ? `${srv.weight} ${srv.port} ${data.content.trim()}`
                  : data.type === 'CAA'
                    ? `${caa.flags} ${caa.tag} ${data.content.trim()}`
                    : data.content,
    })).submit(
        editing.value
            ? update([props.service.id, props.zone.id, editing.value.id])
            : store([props.service.id, props.zone.id]),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (formOpen.value = false),
        },
    );
};

const removal = useForm({ dns: undefined as string | undefined });
const removing = ref<DnsRecord | null>(null);
const removeOpen = ref(false);

const askRemove = (record: DnsRecord) => {
    removal.clearErrors();
    removing.value = record;
    removeOpen.value = true;
};
const remove = () => {
    if (removing.value) {
        removal.submit(
            destroy([props.service.id, props.zone.id, removing.value.id]),
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => (removeOpen.value = false),
            },
        );
    }
};

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30 [&>option]:bg-background';
</script>

<template>
    <Head :title="`DNS records of ${zone.domain}`" />

    <div class="max-w-5xl px-4 py-6">
        <Link
            :href="
                has_other_zones ? index(service.id) : showService(service.id)
            "
            class="mb-4 inline-flex items-center gap-1 rounded-sm text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <ChevronLeft class="size-4 shrink-0" aria-hidden="true" />
            {{ has_other_zones ? 'All domains' : service.plan_name }}
        </Link>

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex min-w-0 items-center gap-4">
                <span
                    class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                >
                    <Globe class="size-6" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-xl font-semibold tracking-tight break-all">
                        {{ zone.domain }}
                    </h1>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        DNS records
                    </p>
                </div>
            </div>
            <Button class="w-full sm:w-auto" @click="edit(null)">
                <Plus aria-hidden="true" />
                Add record
            </Button>
        </div>

        <p
            class="mt-6 flex gap-3 rounded-xl border bg-muted/40 p-4 text-sm text-muted-foreground"
        >
            <Clock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span
                >Changes can take a few minutes, sometimes up to a day, to be
                seen everywhere. They only work while the domain uses the
                nameservers of your hosting.</span
            >
        </p>

        <div
            v-if="!records.length"
            class="mt-6 flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-16 text-center"
        >
            <h2 class="font-medium">No records yet</h2>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Add an A record to point this domain to a server.
            </p>
            <Button class="mt-6" variant="outline" @click="edit(null)">
                Add the first record
            </Button>
        </div>

        <template v-else>
            <div
                class="mt-6 mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
            >
                <div
                    class="flex flex-wrap gap-1.5"
                    role="group"
                    aria-label="Show only one type"
                >
                    <button
                        v-for="[value, count] in [
                            ['', records.length] as const,
                            ...counts,
                        ]"
                        :key="value"
                        type="button"
                        :aria-pressed="activeType === value"
                        class="rounded-full border px-3 py-1 text-xs font-medium transition-colors outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        :class="
                            activeType === value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="type = value"
                    >
                        {{ value || 'All' }}
                        <span class="ml-0.5 tabular-nums opacity-70">{{
                            count
                        }}</span>
                    </button>
                </div>
                <div class="relative md:w-64">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        class="pl-9"
                        placeholder="Name or value"
                        aria-label="Search records"
                    />
                </div>
            </div>

            <div
                v-if="!shown.length"
                class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
            >
                <p>No record matches.</p>
                <Button
                    variant="outline"
                    size="sm"
                    class="mt-4"
                    @click="clearFilters"
                    >Show all records</Button
                >
            </div>
            <div
                v-else
                class="overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-sm"
            >
                <table class="block w-full text-left text-sm md:table">
                    <thead
                        class="hidden border-b bg-muted/50 text-muted-foreground md:table-header-group"
                    >
                        <tr>
                            <th class="w-24 py-3 pl-5 font-medium">Type</th>
                            <th class="w-1/3 px-3 py-3 font-medium">Name</th>
                            <th class="px-3 py-3 font-medium">Value</th>
                            <th class="w-28 px-3 py-3 font-medium">Refresh</th>
                            <th class="w-24 py-3 pr-5">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="block divide-y md:table-row-group">
                        <tr
                            v-for="record in shown"
                            :key="record.id"
                            class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1.5 p-4 transition-colors hover:bg-muted/30 md:table-row md:align-top"
                        >
                            <td class="md:py-3.5 md:pl-5">
                                <span
                                    class="inline-flex rounded-md px-2 py-0.5 font-mono text-xs font-medium"
                                    :class="
                                        tones[record.type] ??
                                        'bg-muted text-muted-foreground'
                                    "
                                    >{{ record.type }}</span
                                >
                                <span
                                    v-if="record.disabled"
                                    class="ml-2 text-xs text-muted-foreground md:mt-1 md:ml-0 md:block"
                                    >Turned off</span
                                >
                            </td>
                            <td
                                class="col-span-2 min-w-0 font-medium break-all md:px-3 md:py-3.5"
                            >
                                <template v-if="record.name === '@'">{{
                                    zone.domain
                                }}</template>
                                <template v-else
                                    >{{ record.name
                                    }}<span
                                        class="font-normal text-muted-foreground"
                                        >.{{ zone.domain }}</span
                                    ></template
                                >
                            </td>
                            <td class="col-span-2 min-w-0 md:px-3 md:py-3.5">
                                <p
                                    :id="`value-${record.id}`"
                                    class="font-mono text-[0.8125rem] leading-relaxed [overflow-wrap:anywhere]"
                                    :class="{
                                        'line-clamp-2':
                                            isLong(record) &&
                                            !open.has(record.id),
                                    }"
                                >
                                    {{ record.content }}
                                </p>
                                <button
                                    v-if="isLong(record)"
                                    type="button"
                                    class="mt-1 rounded-sm text-xs font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    :aria-expanded="open.has(record.id)"
                                    :aria-controls="`value-${record.id}`"
                                    @click="
                                        open.has(record.id)
                                            ? open.delete(record.id)
                                            : open.add(record.id)
                                    "
                                >
                                    {{
                                        open.has(record.id)
                                            ? 'Show less'
                                            : 'Show all'
                                    }}
                                </button>
                                <p
                                    v-if="record.priority !== null"
                                    class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                                >
                                    Priority {{ record.priority }}
                                </p>
                                <p
                                    v-if="record.locked"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ record.locked }}
                                </p>
                            </td>
                            <td
                                class="col-span-2 text-xs whitespace-nowrap text-muted-foreground md:px-3 md:py-3.5 md:text-sm"
                            >
                                <span class="md:hidden">Refresh: </span
                                >{{ ttlLabel(record.ttl) }}
                            </td>
                            <td
                                class="col-start-2 row-start-1 text-right whitespace-nowrap md:py-2 md:pr-4"
                            >
                                <Lock
                                    v-if="record.locked"
                                    class="my-2 mr-2.5 ml-auto size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <template v-else>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${record.type} record of ${fullName(record.name)}`"
                                        @click="edit(record)"
                                    >
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="text-muted-foreground hover:text-destructive"
                                        :aria-label="`Delete ${record.type} record of ${fullName(record.name)}`"
                                        @click="askRemove(record)"
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <Dialog v-model:open="formOpen">
            <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit record' : 'Add record'
                    }}</DialogTitle>
                    <DialogDescription>{{ kind.about }}</DialogDescription>
                </DialogHeader>
                <form class="min-w-0 space-y-5" @submit.prevent="save">
                    <p
                        v-if="form.errors.dns"
                        role="alert"
                        class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm"
                    >
                        {{ form.errors.dns }}
                    </p>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid content-start gap-2">
                            <Label for="type">Type</Label>
                            <select
                                id="type"
                                v-model="form.type"
                                :class="control"
                                @change="changeType"
                            >
                                <option v-for="item in types" :key="item">
                                    {{ item }}
                                </option>
                            </select>
                            <InputError :message="form.errors.type" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="ttl">Refresh time</Label>
                            <select
                                id="ttl"
                                v-model.number="form.ttl"
                                :class="control"
                                aria-describedby="ttl-hint"
                            >
                                <option
                                    v-for="seconds in ttls"
                                    :key="seconds"
                                    :value="seconds"
                                >
                                    {{ ttlLabel(seconds) }}
                                </option>
                            </select>
                            <p id="ttl-hint" class="sr-only">
                                How long others may remember this record (TTL)
                            </p>
                            <InputError :message="form.errors.ttl" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                            :placeholder="kind.name"
                            :aria-invalid="!!form.errors.name"
                            aria-describedby="name-hint"
                        />
                        <p
                            id="name-hint"
                            class="text-sm break-words text-muted-foreground"
                        >
                            <template v-if="form.type === 'NS'"
                                >The part before .{{ zone.domain }}</template
                            >
                            <template v-else
                                >The part before .{{ zone.domain }}, or @ for
                                the domain itself</template
                            >
                        </p>
                        <InputError :message="form.errors.name" />
                    </div>

                    <div
                        v-if="form.type === 'MX' || form.type === 'SRV'"
                        class="grid gap-2"
                        :class="{ 'grid-cols-3 gap-4': form.type === 'SRV' }"
                    >
                        <div class="grid content-start gap-2">
                            <Label for="priority">Priority</Label>
                            <Input
                                id="priority"
                                v-model="form.priority"
                                type="number"
                                min="0"
                                max="65535"
                                required
                                :aria-invalid="!!form.errors.priority"
                                aria-describedby="priority-hint"
                            />
                        </div>
                        <template v-if="form.type === 'SRV'">
                            <div class="grid content-start gap-2">
                                <Label for="weight">Weight</Label>
                                <Input
                                    id="weight"
                                    v-model="srv.weight"
                                    type="number"
                                    min="0"
                                    max="65535"
                                    required
                                />
                            </div>
                            <div class="grid content-start gap-2">
                                <Label for="port">Port</Label>
                                <Input
                                    id="port"
                                    v-model="srv.port"
                                    type="number"
                                    min="0"
                                    max="65535"
                                    required
                                    placeholder="5060"
                                />
                            </div>
                        </template>
                        <div class="col-span-full space-y-2">
                            <p
                                id="priority-hint"
                                class="text-sm text-muted-foreground"
                            >
                                The lowest priority is tried first.
                            </p>
                            <InputError :message="form.errors.priority" />
                        </div>
                    </div>

                    <div
                        v-if="form.type === 'CAA'"
                        class="grid gap-4 sm:grid-cols-2"
                    >
                        <div class="grid content-start gap-2">
                            <Label for="caa-tag">Rule</Label>
                            <select
                                id="caa-tag"
                                v-model="caa.tag"
                                :class="control"
                            >
                                <option
                                    v-for="(label, tag) in caaTags"
                                    :key="tag"
                                    :value="tag"
                                >
                                    {{ label }} ({{ tag }})
                                </option>
                            </select>
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="caa-flags">Flag</Label>
                            <Input
                                id="caa-flags"
                                v-model="caa.flags"
                                type="number"
                                min="0"
                                max="255"
                                required
                                aria-describedby="caa-flags-hint"
                            />
                            <p
                                id="caa-flags-hint"
                                class="text-sm text-muted-foreground"
                            >
                                Nearly always 0
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="content">{{ kind.label }}</Label>
                        <textarea
                            v-if="form.type === 'TXT'"
                            id="content"
                            v-model="form.content"
                            rows="4"
                            required
                            maxlength="2048"
                            spellcheck="false"
                            :class="control"
                            class="font-mono break-all"
                            :placeholder="kind.example"
                            :aria-invalid="!!form.errors.content"
                            aria-describedby="content-hint"
                        ></textarea>
                        <Input
                            v-else
                            id="content"
                            v-model="form.content"
                            required
                            maxlength="2048"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                            :placeholder="
                                form.type === 'CAA' && caa.tag === 'iodef'
                                    ? 'mailto:you@example.com'
                                    : kind.example
                            "
                            :aria-invalid="!!form.errors.content"
                            aria-describedby="content-hint"
                        />
                        <p
                            v-if="kind.hint"
                            id="content-hint"
                            class="text-sm text-muted-foreground"
                        >
                            {{ kind.hint }}
                        </p>
                        <InputError
                            class="break-words"
                            :message="form.errors.content"
                        />
                    </div>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary" type="button"
                                >Cancel</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="form.processing">
                            <Spinner v-if="form.processing" />
                            {{ editing ? 'Save record' : 'Add record' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="removeOpen">
            <DialogContent v-if="removing">
                <DialogHeader>
                    <DialogTitle
                        >Delete this {{ removing.type }} record?</DialogTitle
                    >
                    <DialogDescription>
                        What uses it, such as your website or email, can stop
                        working.
                    </DialogDescription>
                </DialogHeader>
                <div class="min-w-0 rounded-lg border bg-muted/40 p-3 text-sm">
                    <p class="font-medium break-all">
                        {{ fullName(removing.name) }}
                    </p>
                    <p
                        class="mt-1 line-clamp-3 font-mono text-xs break-all text-muted-foreground"
                    >
                        {{ removing.content }}
                    </p>
                </div>
                <p
                    v-if="removal.errors.dns"
                    role="alert"
                    class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm"
                >
                    {{ removal.errors.dns }}
                </p>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="removal.processing"
                        @click="remove"
                    >
                        <Spinner v-if="removal.processing" />
                        Delete record
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
