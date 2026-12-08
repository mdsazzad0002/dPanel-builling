export type InvoiceStatus = 'unpaid' | 'paid' | 'refunded' | 'cancelled';
export type PaymentStatus = 'pending' | 'review' | 'completed' | 'failed';

export type InvoiceRow = {
    id: number;
    number: string;
    status: InvoiceStatus;
    currency: string;
    total: number;
    created_at: string;
    due_at: string | null;
    paid_at: string | null;
};

export type InvoiceDetails = InvoiceRow & {
    subtotal: number;
    discount: number;
    tax_name: string | null;
    /** Hundredths of a percent. */
    tax_rate: number;
    tax: number;
    seller: Record<string, string | null>;
    client: Record<string, string | null>;
    balance: number;
    items: { id: number; description: string; amount: number }[];
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
