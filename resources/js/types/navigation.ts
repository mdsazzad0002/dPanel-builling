import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavSection = {
    title: string;
    icon: LucideIcon;
    /** Not needed every day. */
    isClosed?: boolean;
    /** `countOf` says what the number is, for people who do not see it. */
    items: (NavItem & { count?: number; countOf?: string })[];
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};
