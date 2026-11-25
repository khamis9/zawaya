import { DirectionProvider } from '@radix-ui/react-direction';
import type { ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Wraps every page with direction-aware providers.
 *
 * The server renders `<html lang dir>` for the first paint; this keeps them
 * in sync when the language changes without a full reload.
 */
export default function RootLayout({ children }: { children: ReactNode }) {
    const { locale, direction } = useTranslation();
    const impersonation = usePage().props.impersonation;

    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
    }, [locale, direction]);

    // A Radix modal layer (menu, dialog, sheet) that unmounts while a visit
    // lands can leave `pointer-events: none` on the body, and the new page
    // then ignores every click until a reload. Once the layers have had time
    // to close, lift it if no modal layer is open any more.
    useEffect(
        () =>
            router.on('navigate', () => {
                window.setTimeout(() => {
                    if (
                        document.body.style.pointerEvents === 'none' &&
                        !document.querySelector(
                            '[role=dialog][data-state=open], [role=alertdialog][data-state=open], [role=menu][data-state=open]',
                        )
                    ) {
                        document.body.style.removeProperty('pointer-events');
                    }
                }, 400);
            }),
        [],
    );

    return (
        <DirectionProvider dir={direction}>
            <TooltipProvider>
                {/* On every page, error pages included, so there is always a way back. */}
                <div
                    className="contents"
                    data-impersonating={impersonation ? '' : undefined}
                >
                    {impersonation && (
                        <ImpersonationBanner name={impersonation.name} />
                    )}
                    {children}
                </div>
                <Toaster />
            </TooltipProvider>
        </DirectionProvider>
    );
}
