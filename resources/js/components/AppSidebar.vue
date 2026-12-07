<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChartNoAxesColumn,
    Globe,
    HardDrive,
    House,
    LifeBuoy,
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
import { settingPages } from '@/lib/settingPages';
import { dashboard, home } from '@/routes';
import { index as activity } from '@/routes/admin/activity';
import { index as coupons } from '@/routes/admin/coupons';
import { index as customers } from '@/routes/admin/customers';
import { index as adminDomains } from '@/routes/admin/domains';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as plans } from '@/routes/admin/plans';
import { show as income } from '@/routes/admin/reports';
import { index as servers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { index as adminTickets } from '@/routes/admin/tickets';
import { index as tlds } from '@/routes/admin/tlds';
import { index as transfers } from '@/routes/admin/transfers';
import { index as domains, search as findDomain } from '@/routes/domains';
import { index as invoices } from '@/routes/invoices';
import { index as services } from '@/routes/services';
import { create as openTicket, index as tickets } from '@/routes/tickets';
import type { NavItem, NavSection } from '@/types';

const start: NavItem = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutGrid,
};

const page = usePage();

const staffTickets = computed<NavSection['items'][number]>(() => ({
    title: 'All tickets',
    href: adminTickets(),
    count: page.props.open_tickets ?? undefined,
    countOf: 'wait for an answer',
}));

const adminSections = computed<NavSection[]>(() => [
    {
        title: 'Customers',
        icon: Users,
        items: [
            { title: 'All customers', href: customers() },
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
        title: 'Support',
        icon: LifeBuoy,
        items: [staffTickets.value],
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
        title: 'Servers',
        icon: Server,
        items: [
            { title: 'All servers', href: servers() },
            {
                title: 'Transfers',
                href: transfers(),
                count: page.props.staff_todo?.transfers,
                countOf: 'need attention',
            },
        ],
    },
    {
        title: 'Reports',
        icon: ChartNoAxesColumn,
        items: [
            { title: 'Income', href: income() },
            { title: 'Activity', href: activity() },
        ],
    },
    {
        title: 'Settings',
        icon: Settings,
        isLink: true,
        items: settingPages,
    },
    {
        title: 'My account',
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
    {
        title: 'Support',
        icon: LifeBuoy,
        items: [
            {
                title: 'My tickets',
                href: tickets(),
                count: page.props.answered_tickets,
                countOf: 'answered',
            },
            { title: 'Open a ticket', href: openTicket() },
        ],
    },
]);

const sections = computed(() => {
    switch (page.props.auth.user?.role) {
        case 'admin':
            return adminSections.value;
        case 'staff':
            return [
                {
                    title: 'Customers',
                    icon: Users,
                    items: [staffTickets.value],
                },
                ...customerSections.value,
            ];
        default:
            return customerSections.value;
    }
});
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
