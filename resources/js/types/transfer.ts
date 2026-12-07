export type TransferStatus =
    | 'running'
    | 'failed'
    | 'review'
    | 'completed'
    | 'cancelled';

/** Hosting that moves to another server. */
export type TransferRow = {
    id: number;
    status: TransferStatus;
    error: string | null;
    /** Null when the server was removed. */
    from: string | null;
    to: string | null;
    /** What is copied. Null while it is looked up. */
    sites:
        | {
              kind: 'website' | 'dns' | 'mail';
              domain: string;
              status:
                  | 'waiting'
                  | 'packing'
                  | 'copying'
                  | 'importing'
                  | 'done'
                  | 'skipped';
              note: string | null;
              percent: number | null;
          }[]
        | null;
    /** The server with an account that is not used and could not be closed. */
    to_close: string | null;
    created_at: string;
    finished_at: string | null;
};
