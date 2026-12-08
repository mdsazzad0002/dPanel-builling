import type { Directive } from 'vue';
import type { Brand } from '@/lib/brand';
import type { Auth } from '@/types/auth';
import type { PlanCategoryInfo } from '@/types/plan';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            tagline: string | null;
            support: { email: string | null; phone: string | null };
            store_categories: PlanCategoryInfo[];
            brand: Brand;
            auth: Auth;
            unpaid_invoices: number;
            answered_tickets: number;
            /** Only for administrators and staff. */
            open_tickets: number | null;
            /** Only for admins. */
            staff_todo: {
                services: number;
                domains: number;
                invoices: number;
                transfers: number;
            } | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
