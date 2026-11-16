import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

export type RecordTab = {
    value: string;
    label: string;
    icon?: LucideIcon;
    content?: ReactNode;
};

/**
 * The tabs under a record's details (its preforms, account, activity…).
 * Opens on the first tab. On phones the tab row scrolls
 * sideways and keeps the selected tab in view.
 */
export function RecordTabs({
    tabs,
    label,
}: {
    tabs: RecordTab[];
    label: string;
}) {
    const [value, setValue] = useState(tabs[0].value);
    const scroller = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const container = scroller.current;
        const active = container?.querySelector('[data-state=active]');

        if (!container || !active) {
            return;
        }

        // Physical deltas, so this works whichever way the row scrolls (RTL too).
        const box = container.getBoundingClientRect();
        const tab = active.getBoundingClientRect();

        if (tab.right > box.right) {
            container.scrollLeft += tab.right - box.right + 16;
        } else if (tab.left < box.left) {
            container.scrollLeft -= box.left - tab.left + 16;
        }
    }, [value]);

    return (
        <Tabs value={value} onValueChange={setValue} className="gap-4">
            <div
                ref={scroller}
                className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"
            >
                <TabsList aria-label={label}>
                    {tabs.map((tab) => (
                        <TabsTrigger
                            key={tab.value}
                            value={tab.value}
                            className="flex-none px-3.5"
                        >
                            {tab.icon && (
                                <tab.icon
                                    aria-hidden="true"
                                    className="hidden sm:block"
                                />
                            )}
                            {tab.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </div>
            {tabs.map((tab) => (
                <TabsContent key={tab.value} value={tab.value}>
                    {tab.content}
                </TabsContent>
            ))}
        </Tabs>
    );
}
