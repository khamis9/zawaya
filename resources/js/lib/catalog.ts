import type { TranslateFn } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import type {
    CustomerType,
    FurnitureModel,
    FurnitureModelPiece,
    LivingRoomSize,
    ProductCategory,
    ShowroomDisplayItem,
} from '@/types';

/** Mirrors App\Enums\ProductCategory, in display order. */
export const PRODUCT_CATEGORIES: ProductCategory[] = [
    'living_rooms',
    'bedrooms',
    'dining_rooms',
    'kitchens',
    'tables',
    'curtains',
    'other',
];

/** Mirrors App\Enums\LivingRoomSize. */
export const LIVING_ROOM_SIZES: LivingRoomSize[] = [
    'large',
    'medium',
    'small',
    'pouf',
    'chaise_longue',
];

export type SuggestedPiece = {
    name: TranslationKey;
    size_type: LivingRoomSize | null;
};

/**
 * The usual pieces per category, offered when a model has none yet. Names are
 * inserted in the user's language and stay editable.
 */
export const SUGGESTED_PIECES: Partial<
    Record<ProductCategory, SuggestedPiece[]>
> = {
    living_rooms: LIVING_ROOM_SIZES.map((size) => ({
        name: `models.suggested.${size}` as TranslationKey,
        size_type: size,
    })),
    bedrooms: (
        ['bed', 'wardrobe', 'commode', 'mirror', 'nightstand'] as const
    ).map((piece) => ({
        name: `models.suggested.${piece}` as TranslationKey,
        size_type: null,
    })),
    dining_rooms: (['table', 'chair', 'buffet'] as const).map((piece) => ({
        name: `models.suggested.${piece}` as TranslationKey,
        size_type: null,
    })),
};

/**
 * The price shown for a model: the full-set retail price, else the lowest
 * piece price ("From $X"), else nothing.
 */
export function modelHeadlinePrice(model: FurnitureModel): {
    amount: string | null;
    from: boolean;
} {
    if (model.set_retail_price !== null) {
        return { amount: model.set_retail_price, from: false };
    }

    return {
        amount: model.from_price ?? null,
        from: (model.from_price ?? null) !== null,
    };
}

/**
 * Prefill price for a customer type. Wholesale falls back to retail
 * (mirrors FurnitureModel::setPriceFor / FurnitureModelPiece::priceFor).
 */
export function priceFor(
    retail: string | null,
    wholesale: string | null,
    type: CustomerType,
): string | null {
    return type === 'wholesale' ? (wholesale ?? retail) : retail;
}

/** The sum of retail prices for chosen pieces and quantities, as a decimal string. */
export function piecesRetailTotal(
    pieces: readonly FurnitureModelPiece[],
    quantities: Record<number, number>,
): string | null {
    let cents = 0;
    let any = false;

    for (const piece of pieces) {
        const quantity = quantities[piece.id] ?? 0;

        if (quantity > 0 && piece.retail_price !== null) {
            cents += Math.round(Number(piece.retail_price) * 100) * quantity;
            any = true;
        }
    }

    return any ? (cents / 100).toFixed(2) : null;
}

/** What a display item shows: "Full set", or "2 × 3-seater sofa · 1 × Pouf". */
export function displayedSummary(
    item: ShowroomDisplayItem,
    t: TranslateFn,
): string {
    if (item.sale_unit === 'set' || !item.pieces || item.pieces.length === 0) {
        return t('showroom_display.full_set');
    }

    return item.pieces
        .map((piece) => `${piece.quantity} × ${piece.name}`)
        .join(' · ');
}
