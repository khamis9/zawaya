import type { ReactNode } from 'react';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** One button on the toast (Undo…): an Inertia visit the server prepared. */
    action?: {
        label: string;
        url: string;
        method: 'post' | 'put' | 'patch' | 'delete';
        data?: Record<string, string | number | null>;
    };
};

export type AuthLayoutProps = {
    children?: ReactNode;
    title?: string;
    description?: string;
};
