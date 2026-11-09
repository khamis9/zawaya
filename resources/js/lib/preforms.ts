import { priceFor } from '@/lib/catalog';
import type {
    CustomerType,
    DiscountType,
    FurnitureModel,
    FurnitureModelPiece,
} from '@/types';

const AMOUNT = /^\d+(\.\d{1,2})?$/;

/**
 * Whole cents from a typed amount; anything that isn't an amount counts as 0.
 * The figures on screen are a preview: the server calculates the real ones.
 */
export function toCents(value: string | null | undefined): number {
    const text = (value ?? '').trim();

    if (!AMOUNT.test(text)) {
        return 0;
    }

    const [whole, fraction = ''] = text.split('.');

    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

export function fromCents(cents: number): string {
    return (cents / 100).toFixed(2);
}

/** Mirrors App\Support\Money::percentOf (rounds half up to the cent). */
export function percentOf(cents: number, percent: string): number {
    return Math.floor((cents * toCents(percent) + 5000) / 10000);
}

export function discountCents(
    subtotal: number,
    type: DiscountType,
    value: string,
): number {
    return type === 'percent'
        ? Math.min(percentOf(subtotal, value), subtotal)
        : Math.min(toCents(value), subtotal);
}

/** The full-set price for a customer, else the sum of the pieces' prices. */
export function setPrefill(
    model: FurnitureModel,
    type: CustomerType,
): string | null {
    const setPrice = priceFor(
        model.set_retail_price,
        model.set_wholesale_price,
        type,
    );

    if (setPrice !== null) {
        return setPrice;
    }

    const prices = (model.pieces ?? [])
        .map((piece) => piecePrefill(piece, type))
        .filter((price): price is string => price !== null);

    return prices.length > 0
        ? fromCents(prices.reduce((sum, price) => sum + toCents(price), 0))
        : null;
}

export function piecePrefill(
    piece: FurnitureModelPiece,
    type: CustomerType,
): string | null {
    return priceFor(piece.retail_price, piece.wholesale_price, type);
}
