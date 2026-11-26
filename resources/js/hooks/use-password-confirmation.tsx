import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmPasswordDialog } from '@/components/confirm-password-dialog';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { confirmation } from '@/routes/password';

/**
 * Ask for the password before an action the server protects with
 * `password.confirm`, without leaving the form: when it was confirmed within
 * Laravel's window the action runs straight away, otherwise a dialog asks
 * first. The server checks again on the action itself.
 *
 * @example
 * const { confirmThen, passwordDialog } = usePasswordConfirmation();
 * confirmThen(() => router.put(url, data)); // and render {passwordDialog}
 */
export function usePasswordConfirmation(): {
    confirmThen: (action: () => void) => void;
    /** True while the window is being checked. */
    checking: boolean;
    passwordDialog: ReactNode;
} {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [checking, setChecking] = useState(false);
    const pending = useRef<(() => void) | null>(null);

    const confirmThen = (action: () => void): void => {
        setChecking(true);

        void getJson<{ confirmed: boolean }>(confirmation.url())
            .then(({ confirmed }) => {
                if (confirmed) {
                    action();

                    return;
                }

                pending.current = action;
                setOpen(true);
            })
            .catch(() => toast.error(t('common.something_went_wrong')))
            .finally(() => setChecking(false));
    };

    return {
        confirmThen,
        checking,
        passwordDialog: (
            <ConfirmPasswordDialog
                open={open}
                onClose={() => {
                    pending.current = null;
                    setOpen(false);
                }}
                onConfirmed={() => {
                    const action = pending.current;
                    pending.current = null;
                    setOpen(false);
                    action?.();
                }}
            />
        ),
    };
}
