<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarClock,
    Coins,
    CreditCard,
    Globe,
    GlobeLock,
    HardDrive,
    House,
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
import NavSections from '@/components/NavSections.vue';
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
import { dashboard, home } from '@/routes';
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
import { index as domains, search as findDomain } from '@/routes/domains';
import { index as invoices } from '@/routes/invoices';
import { index as services } from '@/routes/services';
import type { NavItem, NavSection } from '@/types';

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

const customerSections = computed<NavSection[]>(() => [
    {
        title: 'Hosting',
        icon: HardDrive,
        items: [
            { title: 'My hosting', href: services() },
            { title: 'Order hosting', href: `${home.url()}#plans` },
        ],
    },
    {
        title: 'Domains',
        icon: Globe,
        items: [
            { title: 'My domains', href: domains() },
            { title: 'Register a domain', href: findDomain() },
        ],
    },
    {
        title: 'Billing',
        icon: ReceiptText,
        items: [
            {
                title: 'My invoices',
                href: invoices(),
                count: page.props.unpaid_invoices,
            },
        ],
    },
]);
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
            <template v-if="isAdmin">
                <NavMain :items="mainNavItems" />
                <NavMain label="Admin" :items="adminNavItems" />
            </template>
            <NavSections
                v-else
                :home="mainNavItems[0]"
                :sections="customerSections"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser v-if="isAdmin" />
            <!-- Customers have their own menu at the top right. -->
            <SidebarMenu v-else>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Visit home page"
                        class="h-10 font-medium"
                    >
                        <Link :href="home()">
                            <House aria-hidden="true" />
                            <span>Visit home page</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
