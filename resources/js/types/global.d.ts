import type { Direction, Locale, Translations } from '@/lib/i18n';
import type { Auth } from '@/types/auth';
import type {
    Catalog,
    Customer,
    FurnitureModel,
    ManagedUser,
    Supplier,
} from '@/types/models';
import type { FlashToast } from '@/types/ui';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            locale: Locale;
            direction: Direction;
            translations: Translations;
            auth: Auth;
            /** Set while an administrator is logged in as this user. */
            impersonation: { name: string } | null;
            sidebarOpen: boolean;
            uploads: {
                /** The largest photo the server accepts (our rule or PHP's limit). */
                max_image_bytes: number;
                /** PHP's limit for one whole request (several photos together). */
                max_post_bytes: number;
                max_file_uploads: number;
            };
            /** The managed product categories and living-room sizes; null for guests. */
            catalog: Catalog | null;
            /** The bell's unread count at the time of the visit. */
            notifications: { unread: number };
            /** Web Push (VAPID) public key; null when push isn't configured. */
            push: { vapid_public_key: string | null };
            /** The language documents print in when none is chosen; null for guests. */
            print: { default_language: Locale | null };
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: FlashToast;
            /** The record a form just created or updated, for the form that sent it. */
            saved?: {
                customer?: Customer;
                supplier?: Supplier;
                user?: ManagedUser;
                model?: FurnitureModel;
            };
        };
        layoutProps: {
            title?: string;
            description?: string;
        };
    }
}
