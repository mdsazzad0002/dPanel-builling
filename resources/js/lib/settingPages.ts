import { edit as automation } from '@/routes/admin/automation';
import { edit as payments } from '@/routes/admin/billing';
import { index as currencies } from '@/routes/admin/currencies';
import { edit as domains } from '@/routes/admin/domain-settings';
import { index as emails } from '@/routes/admin/emails';
import { edit as login } from '@/routes/admin/login-settings';
import { edit as general } from '@/routes/admin/settings';
import type { NavItem } from '@/types';

/** The tabs of Settings, and what makes it the current one in the menu. */
export const settingPages: NavItem[] = [
    { title: 'General', href: general() },
    { title: 'Payments', href: payments() },
    { title: 'Currencies', href: currencies() },
    { title: 'Domains', href: domains() },
    { title: 'Login', href: login() },
    { title: 'Automation', href: automation() },
    { title: 'Emails', href: emails() },
];
