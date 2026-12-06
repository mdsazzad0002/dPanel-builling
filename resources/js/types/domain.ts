export type DomainStatus =
    | 'pending'
    | 'transferring'
    | 'active'
    | 'expired'
    | 'closed';

/** `likely` looks free, but the staff check it after the order. `unknown` cannot be ordered now. */
export type Availability = 'available' | 'taken' | 'likely' | 'unknown';

export type DomainRow = {
    id: number;
    name: string;
    status: DomainStatus;
    auto_renew: boolean;
    expires_at: string | null;
    created_at: string;
};
