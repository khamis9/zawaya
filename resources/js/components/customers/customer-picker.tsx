import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Combobox } from '@/components/combobox';
import { CustomerSheet } from '@/components/customers/customer-sheet';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { PhoneLink } from '@/components/phone-link';
import { CommandItem } from '@/components/ui/command';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { search } from '@/routes/customers';
import type { Customer } from '@/types';

type CustomerPickerProps = {
    value: Customer | null;
    onChange: (customer: Customer | null) => void;
    id?: string;
    invalid?: boolean;
    required?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    disabled?: boolean;
};

/**
 * Choose a customer by name or phone. When nobody matches, "New customer"
 * opens the customer form (prefilled with what was typed) and selects the
 * customer once saved. Built for the preform screen; used in the styleguide.
 */
export function CustomerPicker({
    value,
    onChange,
    ...props
}: CustomerPickerProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState<{
        name?: string;
        phone?: string;
    } | null>(null);

    return (
        <>
            <Combobox<Customer>
                {...props}
                value={value}
                onChange={onChange}
                load={(query, signal) =>
                    getJson<Customer[]>(
                        search.url({ query: { q: query } }),
                        signal,
                    )
                }
                getKey={(customer) => String(customer.id)}
                renderValue={(customer) => (
                    <span className="flex items-center gap-2">
                        <span className="truncate">{customer.name}</span>
                        {/* A value rebuilt from a saved record may carry only id and name. */}
                        {customer.phone && (
                            <PhoneLink
                                phone={customer.phone}
                                className="shrink-0 text-xs text-muted-foreground"
                            />
                        )}
                    </span>
                )}
                renderOption={(customer) => (
                    <span className="flex w-full min-w-0 items-center gap-3">
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-medium text-foreground">
                                {customer.name}
                            </span>
                            <span className="flex items-center gap-2 text-xs text-muted-foreground">
                                <PhoneLink phone={customer.phone} />
                                {customer.area && (
                                    <>
                                        <span aria-hidden="true">·</span>
                                        <span className="truncate">
                                            {customer.area.name}
                                        </span>
                                    </>
                                )}
                            </span>
                        </span>
                        <CustomerTypeBadge type={customer.type} />
                    </span>
                )}
                placeholder={t('customers.picker.placeholder')}
                searchPlaceholder={t('customers.search_placeholder')}
                emptyText={(query) =>
                    query === ''
                        ? t('table.empty_title')
                        : t('customers.picker.empty', { query })
                }
                groupHeading={(query) =>
                    query === ''
                        ? t('customers.picker.recent')
                        : t('customers.picker.results')
                }
                footer={
                    can('customers.create')
                        ? (query, close) => (
                              <CommandItem
                                  value="__new_customer"
                                  onSelect={() => {
                                      const isPhone = /^[+\d\s()-]{3,}$/.test(
                                          query,
                                      );
                                      setCreating(
                                          isPhone
                                              ? { phone: query }
                                              : { name: query },
                                      );
                                      close();
                                  }}
                                  className="font-medium text-caramel-ink"
                              >
                                  <UserPlus
                                      aria-hidden="true"
                                      className="text-caramel-ink"
                                  />
                                  {t('customers.new')}
                              </CommandItem>
                          )
                        : undefined
                }
            />
            <CustomerSheet
                open={creating !== null}
                onOpenChange={(open) => !open && setCreating(null)}
                initialValues={creating ?? undefined}
                onSaved={onChange}
                restoreInPlace
            />
        </>
    );
}
