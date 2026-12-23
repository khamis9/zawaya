import { Controller } from 'react-hook-form';
import type { Control, FieldPath, FieldValues } from 'react-hook-form';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';

/**
 * A quantity chosen with − and + (1 up to `max`), for "how many of these":
 * selling part of an item, taking part of the stock out, putting part of it in
 * the showroom. Shows the server's error under it.
 */
export function QuantityStepperField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    max,
}: {
    // `any` mirrors react-hook-form's own Control defaults for transformed schemas.
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: string;
    max: number;
}) {
    return (
        <Controller
            control={control}
            name={name}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid}>
                    <FieldLabel>{label}</FieldLabel>
                    <QuantityStepper
                        value={Number(field.value ?? 1)}
                        getValue={() => Number(field.value ?? 1)}
                        onChange={(next) => field.onChange(next)}
                        label={label}
                        min={1}
                        max={max}
                    />
                    {description && (
                        <FieldDescription>{description}</FieldDescription>
                    )}
                    <FieldError errors={[fieldState.error]} />
                </Field>
            )}
        />
    );
}
