import { Boxes, Plus } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { CardGrid } from '@/components/models/model-card';
import { SupplierItemCard } from '@/components/supplier-items/supplier-item-card';
import { SupplierItemSheet } from '@/components/supplier-items/supplier-item-sheet';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import type { Supplier, SupplierItem } from '@/types';

/** A supplier's catalog on its page, active items first. */
export function SupplierItemsTab({
    supplier,
    items,
}: {
    supplier: Supplier;
    items: SupplierItem[];
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const canCreate =
        can('supplier_items.create') && supplier.deleted_at === null;

    return (
        <section className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-6">
            {canCreate && (
                <Button onClick={() => setAdding(true)}>
                    <Plus aria-hidden="true" />
                    {t('supplier_items.new')}
                </Button>
            )}

            {items.length === 0 ? (
                <EmptyState
                    variant="plain"
                    icon={Boxes}
                    title={t('supplier_items.empty_title')}
                    className="py-8"
                />
            ) : (
                <CardGrid label={t('modules.supplier_items.title')}>
                    {items.map((item) => (
                        <li key={item.id}>
                            <SupplierItemCard
                                item={item}
                                showSupplier={false}
                            />
                        </li>
                    ))}
                </CardGrid>
            )}

            {canCreate && (
                <SupplierItemSheet
                    open={adding}
                    onOpenChange={setAdding}
                    supplier={{ id: supplier.id, name: supplier.name }}
                />
            )}
        </section>
    );
}
