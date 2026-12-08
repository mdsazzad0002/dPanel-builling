<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

/** The kind of dPanel account a plan gives, and the most it may do there. */
const props = defineProps<{
    access: { role: string; permissions: string[] } | null;
    /** What each kind of account can get. */
    permissions: Record<string, string[]>;
    errors: Record<string, string>;
}>();

const labels: Record<string, string> = {
    manage_websites: 'Websites',
    use_file_manager: 'File manager',
    manage_ssl: 'SSL certificates',
    manage_cron_jobs: 'Cron jobs',
    manage_redis: 'Redis',
    manage_git: 'Git and GitHub',
    use_terminal: 'Website terminal',
    manage_dns: 'DNS',
    manage_email: 'Email accounts',
    manage_databases: 'Databases',
    manage_backups: 'Backups and trash',
    manage_mail_dns: 'Email DNS guide',
    view_mail_health: 'Mail health',
    manage_users: 'Manage own customers',
    manage_php: 'PHP versions and settings',
    manage_migrations: 'Migrations',
    view_monitoring: 'Server monitoring',
};

// Not for a new customer plan, as in dPanel itself.
const extra = ['manage_mail_dns', 'view_mail_health'];
const defaults = (role: string) =>
    (props.permissions[role] ?? []).filter(
        (name) => role === 'reseller' || !extra.includes(name),
    );
const role = ref(props.access?.role ?? 'general');
const chosen = ref<string[]>(props.access?.permissions ?? defaults(role.value));
const changeRole = () => {
    chosen.value = defaults(role.value);
};
const firstError = () =>
    props.errors['access.permissions'] ??
    Object.entries(props.errors).find(([key]) =>
        key.startsWith('access.permissions.'),
    )?.[1];
</script>

<template>
    <div class="space-y-4 rounded-lg border p-4">
        <div class="grid gap-2">
            <Label for="access_role">Account in dPanel</Label>
            <select
                id="access_role"
                v-model="role"
                name="access[role]"
                class="w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30"
                @change="changeRole"
            >
                <option value="general">Customer</option>
                <option value="reseller">Reseller</option>
            </select>
            <InputError :message="errors['access.role']" />
        </div>
        <fieldset>
            <legend class="text-sm font-medium">Permissions</legend>
            <p class="mt-1 mb-3 text-sm text-muted-foreground">
                The most an account with this plan may do. In dPanel you can
                take permissions away for one user, not add others.
            </p>
            <div class="grid gap-2 sm:grid-cols-2">
                <label
                    v-for="name in permissions[role]"
                    :key="name"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="chosen"
                        type="checkbox"
                        name="access[permissions][]"
                        :value="name"
                        class="size-4 accent-primary"
                    />
                    {{ labels[name] ?? name }}
                </label>
            </div>
            <InputError :message="firstError()" />
        </fieldset>
    </div>
</template>
