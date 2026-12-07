export type TicketStatus = 'open' | 'answered' | 'closed';

export type TicketRow = {
    id: number;
    subject: string;
    status: TicketStatus;
    created_at: string;
    last_reply_at: string | null;
};

export type TicketReply = {
    id: number;
    is_staff: boolean;
    message: string;
    by: string;
    created_at: string;
};
