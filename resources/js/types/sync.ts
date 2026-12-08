/** Something that is on a dPanel server, for the sync page. */
export type PanelAccount = {
    user_id: number;
    name: string;
    email: string;
    role: 'general' | 'reseller';
    status: 'active' | 'suspended' | 'closed';
    delete_after: string | null;
    plan_slug: string | null;
    websites: number;
    /** Sold here. */
    service_id: number | null;
    /** Looked at before, and left as it is. */
    kept: boolean;
};

export type PanelWebsite = {
    id: string;
    domain: string;
    type: 'main' | 'sub' | 'alias';
    aliases: string[];
    owner_id: number | null;
    /** The panel or this billing system runs on it. */
    protected: boolean;
    kept: boolean;
};

export type PanelPackage = {
    slug: string;
    name: string;
    accounts: number;
    sold_as: string | null;
    kept: boolean;
};

export type SyncPlan = {
    id: number;
    name: string;
    prices: { cycle: string; amount: number }[];
};

export type AccountChoice = {
    action: '' | 'bill' | 'keep' | 'remove';
    /** `plan ID:cycle` */
    price: string;
    next_due_at: string;
};

/** `give:user ID` for a website that goes to an account. */
export type WebsiteChoice = '' | 'keep' | 'remove' | `give:${number}`;
export type PackageChoice = '' | 'keep' | 'remove';
