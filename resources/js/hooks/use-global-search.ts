import { useEffect, useState } from 'react';
import { getJson, isAbortError } from '@/lib/http';
import { search } from '@/routes';
import type { SearchGroup } from '@/types';

/** Shorter terms return nothing (the server says so too). */
export const SEARCH_MIN_LENGTH = 2;

/** How long typing pauses before a request goes out. */
const SEARCH_DELAY = 200;

type Settled = { query: string; groups: SearchGroup[]; failed: boolean };

/**
 * The top bar's search as you type: waits for a pause, cancels the request of
 * the previous term, and keeps the last answer on screen while the next one is
 * on its way, so the list doesn't flash empty between keystrokes.
 */
export function useGlobalSearch(query: string) {
    const term = query.trim();
    const ready = term.length >= SEARCH_MIN_LENGTH;
    const [settled, setSettled] = useState<Settled | null>(null);

    useEffect(() => {
        if (!ready) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            getJson<{ groups: SearchGroup[] }>(
                search.url({ query: { q: term } }),
                controller.signal,
            )
                .then((response) =>
                    setSettled({
                        query: term,
                        groups: response.groups,
                        failed: false,
                    }),
                )
                .catch((error: unknown) => {
                    if (!isAbortError(error)) {
                        setSettled({ query: term, groups: [], failed: true });
                    }
                });
        }, SEARCH_DELAY);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [ready, term]);

    const current = ready && settled?.query === term;

    return {
        ready,
        /** An answer for the term typed is not here yet. */
        loading: ready && !current,
        failed: current && settled.failed,
        groups: ready ? (settled?.groups ?? []) : [],
        /** The answer is for the term typed now (not a previous one). */
        settled: current,
    };
}
