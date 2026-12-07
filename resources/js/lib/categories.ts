import type { Component } from 'vue';
import { Briefcase, Cpu, Globe, Mail, Server, Users } from '@lucide/vue';
import { home } from '@/routes';

/** An icon for every category of App\Enums\PlanCategory. */
export const categoryIcons: Record<string, Component> = {
    shared: Server,
    wordpress: Globe,
    business: Briefcase,
    reseller: Users,
    vps: Cpu,
    email: Mail,
};

/** The id of the section of one category on the home page. */
export function categoryAnchor(category: string): string {
    return `plans-${category}`;
}

/** The section of one category on the home page. */
export function categoryUrl(category: string): string {
    return `${home.url()}#${categoryAnchor(category)}`;
}
