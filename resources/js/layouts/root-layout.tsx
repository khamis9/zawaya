import { DirectionProvider } from '@radix-ui/react-direction';
import type { ReactNode } from 'react';
import { useEffect } from 'react';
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

    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
    }, [locale, direction]);

    return (
        <DirectionProvider dir={direction}>
            <TooltipProvider>
                {children}
                <Toaster />
            </TooltipProvider>
        </DirectionProvider>
    );
}
