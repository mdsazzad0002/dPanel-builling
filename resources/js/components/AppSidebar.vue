<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CreditCard,
    Globe,
    KeyRound,
    LayoutGrid,
    Package,
    ReceiptText,
    Server,
    Settings,
    TicketPercent,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { edit as loginSettings } from '@/routes/admin/login-settings';
import { edit as billingSettings } from '@/routes/admin/billing';
import { index as coupons } from '@/routes/admin/coupons';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as plans } from '@/routes/admin/plans';
import { index as servers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { edit as systemSettings } from '@/routes/admin/settings';
import { index as invoices } from '@/routes/invoices';
import { index as services } from '@/routes/services';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    { title: 'Hosting', href: services(), icon: Globe },
    { title: 'Invoices', href: invoices(), icon: ReceiptText },
];

const adminNavItems: NavItem[] = [
    { title: 'All hosting', href: adminServices(), icon: Globe },
    { title: 'All invoices', href: adminInvoices(), icon: ReceiptText },
    { title: 'Plans', href: plans(), icon: Package },
    { title: 'Coupons', href: coupons(), icon: TicketPercent },
    { title: 'Servers', href: servers(), icon: Server },
    { title: 'Login & verification', href: loginSettings(), icon: KeyRound },
    {
        title: 'Payment settings',
        href: billingSettings(),
        icon: CreditCard,
    },
    { title: 'System settings', href: systemSettings(), icon: Settings },
];

const page = usePage();
const isAdmin = computed(() => page.props.auth.user?.role === 'admin');
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
            <NavMain v-if="isAdmin" label="Admin" :items="adminNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
