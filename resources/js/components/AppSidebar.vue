<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Globe,
    HardDrive,
    House,
    LayoutGrid,
    Package,
    ReceiptText,
    Server,
    Settings,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavSections from '@/components/NavSections.vue';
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

const start: NavItem = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutGrid,
};

const page = usePage();

const adminSections = computed<NavSection[]>(() => [
    {
        title: 'Customers',
        icon: Users,
        items: [
            {
                title: 'All hosting',
                href: adminServices(),
                count: page.props.staff_todo?.services,
                countOf: 'need attention',
            },
            {
                title: 'All domains',
                href: adminDomains(),
                count: page.props.staff_todo?.domains,
                countOf: 'need attention',
            },
            {
                title: 'All invoices',
                href: adminInvoices(),
                count: page.props.staff_todo?.invoices,
                countOf: 'with a payment to check',
            },
        ],
    },
    {
        title: 'Products',
        icon: Package,
        items: [
            { title: 'Plans', href: plans() },
            { title: 'Domain prices', href: tlds() },
            { title: 'Coupons', href: coupons() },
        ],
    },
    {
        title: 'System',
        icon: Server,
        items: [
            { title: 'Servers', href: servers() },
            { title: 'Automation', href: automation() },
            { title: 'Emails', href: emails() },
        ],
    },
    {
        title: 'Settings',
        icon: Settings,
        isClosed: true,
        items: [
            { title: 'System settings', href: systemSettings() },
            { title: 'Login & verification', href: loginSettings() },
            { title: 'Currencies', href: currencies() },
            { title: 'Payment settings', href: billingSettings() },
            { title: 'Domain settings', href: domainSettings() },
        ],
    },
    {
        title: 'My own',
        icon: UserRound,
        isClosed: true,
        items: [
            { title: 'My hosting', href: services() },
            { title: 'My domains', href: domains() },
            {
                title: 'My invoices',
                href: invoices(),
                count: page.props.unpaid_invoices,
                countOf: 'unpaid',
            },
        ],
    },
]);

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
                countOf: 'unpaid',
            },
        ],
    },
]);

const sections = computed(() =>
    page.props.auth.user?.role === 'admin'
        ? adminSections.value
        : customerSections.value,
);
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
            <NavSections :home="start" :sections="sections" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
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
