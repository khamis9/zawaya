import type { VisitOptions } from '@inertiajs/core';
import { createInertiaApp } from '@inertiajs/react';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import RootLayout from '@/layouts/root-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Zawaya';

/**
 * Inertia's prefetch cache is keyed by URL and request parameters only, so a
 * page prefetched while hovering a link in English would be served after
 * switching to Arabic (with English text and direction). Sending the current
 * language with every visit and prefetch makes it part of the cache key.
 */
function withLocale(options: VisitOptions): VisitOptions {
    return typeof document === 'undefined'
        ? options
        : {
              ...options,
              headers: {
                  ...options.headers,
                  'X-App-Locale': document.documentElement.lang,
              },
          };
}

void createInertiaApp({
    defaults: { visitOptions: (_href, options) => withLocale(options) },
    title: (title) => (title ? `${title} · ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
            case name.startsWith('errors/'):
                return [RootLayout, AuthLayout];
            case name.startsWith('settings/'):
                return [RootLayout, AppLayout, SettingsLayout];
            default:
                return [RootLayout, AppLayout];
        }
    },
    strictMode: true,
    progress: {
        color: '#CA9768',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// The service worker receives Web Push notifications (public/sw.js). It caches
// nothing, so registering it on every page load is cheap and harmless.
if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .catch(() => undefined);
    });
}
