export type PackageLimits = {
    storage_mb: number;
    websites: number;
    databases: number;
    mailboxes: number;
    /** 0 is unlimited. */
    bandwidth_gb: number;
};

export type ServerPackage = PackageLimits & {
    id: number;
    slug: string;
    name: string;
};

export type PlanCategoryInfo = {
    value: string;
    label: string;
    description: string;
};

export type StorePlan = {
    id: number;
    name: string;
    description: string | null;
    category: string;
    is_featured: boolean;
    features: string[];
    limits: PackageLimits;
    prices: Partial<Record<string, { amount: number; setup_fee: number }>>;
};
