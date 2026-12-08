export type UsageRow = {
    key: string;
    label: string;
    /** Null when dPanel has not measured it yet. */
    used: number | null;
    /** Null without a limit. */
    limit: number | null;
    unit: string;
    percent: number | null;
};

export type AccountUsage = { resources: UsageRow[]; sampled_at: string | null };

/** Deferred: undefined while it loads. `account` is null when dPanel gave no answer. */
export type ServiceUsage = { account: AccountUsage | null };

export type ServerUsage = {
    error: string | null;
    accounts: (AccountUsage & {
        service_id: number;
        plan_name: string;
        email: string;
    })[];
};
