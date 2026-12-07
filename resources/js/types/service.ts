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

/** In the customer's own pages. */
export type CustomerServiceRow = ServiceRow & {
    /** The control panel can be opened now. */
    has_panel: boolean;
};

/** How to reach a virtual server. */
export type VpsDetails = {
    hostname: string | null;
    os: string | null;
    ip_address: string | null;
    username: string;
    /** Only while it is active. */
    root_password: string | null;
};

/** The live state from Proxmox. */
export type VpsState = {
    status: 'running' | 'stopped' | string;
    uptime: number;
    cpu_percent: number;
    cpus: number;
    memory_used_mb: number;
    memory_total_mb: number;
    disk_total_gb: number;
    net_in_mb: number;
    net_out_mb: number;
};
