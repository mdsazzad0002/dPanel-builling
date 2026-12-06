export type ServerStatus = 'unknown' | 'up' | 'degraded' | 'down';

export type ServerMetrics = {
    version?: string;
    uptime_seconds?: number | null;
    cpu_load_percent?: number | null;
    memory?: { used_mb: number; total_mb: number } | null;
    disk?: { used_gb: number; total_gb: number } | null;
    services?: Record<string, string>;
    /** Proxmox: addresses left in the pool. */
    free_ips?: number;
};

export type ServerType = 'dpanel' | 'proxmox';

export type IpAddressRow = {
    id: number;
    address: string;
    prefix: number;
    gateway: string;
    service_id: number | null;
    customer: string | null;
};

export type OsTemplate = { key: string; name: string; vmid: number };

export type ServerCheck = {
    id: number;
    status: ServerStatus;
    response_ms: number | null;
    metrics: ServerMetrics | null;
    problems: string[];
    created_at: string;
};

export type Server = {
    id: number;
    name: string;
    type: ServerType;
    url: string;
    is_active: boolean;
    max_accounts: number | null;
    status: ServerStatus;
    status_changed_at: string | null;
    last_checked_at: string | null;
    latest_check: ServerCheck | null;
};
