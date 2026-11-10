import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            const { action } = data;

            toast[data.type](
                data.message,
                action
                    ? {
                          // Long enough to notice and reach the button.
                          duration: 8000,
                          action: {
                              label: action.label,
                              onClick: () =>
                                  router.visit(action.url, {
                                      method: action.method,
                                      data: action.data ?? {},
                                      preserveScroll: true,
                                      preserveState: true,
                                  }),
                          },
                      }
                    : {},
            );
        });
    }, []);
}
