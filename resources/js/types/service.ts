export type ServiceStatus =
    | 'pending'
    | 'failed'
    | 'active'
    | 'suspended'
    | 'terminated';

export type ServiceRow = {
    id: number;
    plan_name: string;
    status: ServiceStatus;
    cycle: string;
    currency: string;
    /** Each cycle, without tax. */
    amount: number;
    next_due_at: string | null;
    created_at: string;
};
