import { router } from '@inertiajs/react';
import { UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { Trans } from '@/components/trans';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { destroy } from '@/routes/impersonation';

/**
 * Stays at the top of every screen while an administrator is logged in as an
 * employee, with the way back. Its height is `--impersonation-h` (app.css).
 * Printed documents never include it (they are Blade pages; `print:hidden`
 * covers a browser printing an app page).
 */
export function ImpersonationBanner({ name }: { name: string }) {
    const { t } = useTranslation();
    const [leaving, setLeaving] = useState(false);

    return (
        <div
            role="region"
            aria-label={t('impersonation.label')}
            data-test="impersonation-banner"
            className="sticky top-0 z-30 flex h-(--impersonation-h) shrink-0 items-center justify-center gap-3 border-b border-primary-foreground/20 bg-primary px-3 text-primary-foreground sm:gap-4 sm:px-4 print:hidden"
        >
            <UserRoundCheck
                aria-hidden="true"
                className="hidden size-5 shrink-0 sm:block"
            />
            <p className="line-clamp-2 min-w-0 text-sm leading-snug font-medium">
                <Trans
                    k="impersonation.banner"
                    values={{
                        name: <bdi className="font-semibold">{name}</bdi>,
                    }}
                />
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="bg-background"
                disabled={leaving}
                data-test="stop-impersonation"
                onClick={() =>
                    router.delete(destroy.url(), {
                        onStart: () => setLeaving(true),
                        onFinish: () => setLeaving(false),
                    })
                }
            >
                {leaving && <Spinner />}
                {t('impersonation.return')}
            </Button>
        </div>
    );
}
