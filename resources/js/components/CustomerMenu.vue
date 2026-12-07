<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useInitials } from '@/composables/useInitials';

const page = usePage();
const user = computed(() => page.props.auth.user);
const { getInitials } = useInitials();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                class="h-10 shrink-0 gap-2 px-1.5"
                :aria-label="`Your account, ${user.name}`"
                data-test="customer-menu-button"
            >
                <Avatar class="size-8">
                    <AvatarImage v-if="user.avatar" :src="user.avatar" alt="" />
                    <AvatarFallback
                        class="bg-primary text-xs font-semibold text-primary-foreground"
                        >{{ getInitials(user.name) }}</AvatarFallback
                    >
                </Avatar>
                <span class="hidden max-w-32 truncate lg:block">{{
                    user.name
                }}</span>
                <ChevronDown
                    class="hidden size-4 text-muted-foreground lg:block"
                    aria-hidden="true"
                />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="min-w-56 rounded-xl">
            <UserMenuContent :user="user" />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
