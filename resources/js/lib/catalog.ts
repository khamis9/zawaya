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
const CATEGORY_PIECES: Partial<Record<ProductCategory, SuggestedPiece[]>> = {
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

/** Offered with every category, whatever it is. */
const COMMON_PIECES: SuggestedPiece[] = (['pouf', 'chairs'] as const).map(
    (piece) => ({
        name: `models.suggested.${piece}` as TranslationKey,
        size_type: null,
    }),
);

/**
 * The suggested pieces for a category: its own usual pieces, then the ones
 * every category gets (pouf, chairs), without repeating a name. A living-room
 * piece may have no size, as "Chairs" does.
 */
export function suggestedPiecesFor(
    category: ProductCategory | null,
): SuggestedPiece[] {
    const own = category ? (CATEGORY_PIECES[category] ?? []) : [];
    const known = new Set(own.map((piece) => piece.name));

    return [...own, ...COMMON_PIECES.filter((piece) => !known.has(piece.name))];
}

/**
 * The one price a model shows: the set price, or the sum of all its pieces'
 * prices when it has no set price. Never a "from" price. Wholesale falls back
 * to retail (the set price, and per piece), like the server's
 * FurnitureModel::retailPrice() / wholesalePrice(); the server's figure is
 * used when it was sent.
 */
export function modelPrice(
    model: FurnitureModel,
    type: CustomerType,
): string | null {
    const sent = type === 'wholesale' ? model.wholesale_price : model.price;

    if (sent !== undefined) {
        return sent;
    }

    const set = priceFor(
        model.set_retail_price,
        model.set_wholesale_price,
        type,
    );

    if (set !== null) {
        return set;
    }

    let cents = 0;
    let any = false;

    for (const piece of model.pieces ?? []) {
        const price = priceFor(piece.retail_price, piece.wholesale_price, type);

        if (price !== null) {
            cents += Math.round(Number(price) * 100);
            any = true;
        }
    }

    return any ? (cents / 100).toFixed(2) : null;
}

/**
 * Prefill price for a customer type. Wholesale falls back to retail
 * (mirrors FurnitureModel::setPriceFor / FurnitureModelPiece::priceFor).
 * Null when there is none, or when the viewer isn't sent prices.
 */
export function priceFor(
    retail: string | null | undefined,
    wholesale: string | null | undefined,
    type: CustomerType,
): string | null {
    return (type === 'wholesale' ? (wholesale ?? retail) : retail) ?? null;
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

        if (quantity > 0 && piece.retail_price != null) {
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
