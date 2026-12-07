<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarClock,
    Coins,
    CreditCard,
    Globe,
    GlobeLock,
    HardDrive,
    KeyRound,
    LayoutGrid,
    Mail,
    Package,
    ReceiptText,
    Server,
    Settings,
    Tags,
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
import { edit as automation } from '@/routes/admin/automation';
import { edit as billingSettings } from '@/routes/admin/billing';
import { index as currencies } from '@/routes/admin/currencies';
import { index as coupons } from '@/routes/admin/coupons';
import { edit as domainSettings } from '@/routes/admin/domain-settings';
import { index as adminDomains } from '@/routes/admin/domains';
import { index as emails } from '@/routes/admin/emails';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as plans } from '@/routes/admin/plans';
import { index as servers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { edit as systemSettings } from '@/routes/admin/settings';
import { index as tlds } from '@/routes/admin/tlds';
import { index as domains } from '@/routes/domains';
import { index as invoices } from '@/routes/invoices';
import { index as services } from '@/routes/services';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    { title: 'Hosting', href: services(), icon: HardDrive },
    { title: 'Domains', href: domains(), icon: Globe },
    { title: 'Invoices', href: invoices(), icon: ReceiptText },
];

const adminNavItems: NavItem[] = [
    { title: 'All hosting', href: adminServices(), icon: HardDrive },
    { title: 'All domains', href: adminDomains(), icon: Globe },
    { title: 'All invoices', href: adminInvoices(), icon: ReceiptText },
    { title: 'Plans', href: plans(), icon: Package },
    { title: 'Domain prices', href: tlds(), icon: Tags },
    { title: 'Coupons', href: coupons(), icon: TicketPercent },
    { title: 'Servers', href: servers(), icon: Server },
    { title: 'Login & verification', href: loginSettings(), icon: KeyRound },
    { title: 'Currencies', href: currencies(), icon: Coins },
    {
        title: 'Payment settings',
        href: billingSettings(),
        icon: CreditCard,
    },
    { title: 'Domain settings', href: domainSettings(), icon: GlobeLock },
    { title: 'Automation', href: automation(), icon: CalendarClock },
    { title: 'Emails', href: emails(), icon: Mail },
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
