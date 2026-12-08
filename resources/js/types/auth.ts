export type User = {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'staff' | 'client';
    avatar?: string;
    email_verified_at: string | null;
    phone: string | null;
    phone_verified_at: string | null;
    /* @chisel-2fa */
    two_factor_enabled?: boolean;
    /* @end-chisel-2fa */
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type SocialProvider = {
    key: 'google' | 'facebook';
    label: string;
};

export type Auth = {
    user: User;
    /** An administrator looks at the account of this customer. */
    is_impersonated: boolean;
};

/* @chisel-2fa */
export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
/* @end-chisel-2fa */
