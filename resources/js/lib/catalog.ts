import type { TranslateFn } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import type {
    CatalogLayout,
    CatalogSize,
    CustomerType,
    FurnitureModel,
    FurnitureModelPiece,
    LivingRoomSize,
    ProductCategory,
    ShowroomDisplayItem,
} from '@/types';

export type SuggestedPiece = {
    /** Already in the user's language; stays editable. */
    name: string;
    size_type: LivingRoomSize | null;
};

/** Suggested names that exist for the original sizes (the others use the size's own name). */
const SIZE_SUGGESTIONS: Record<string, TranslationKey> = {
    large: 'models.suggested.large',
    medium: 'models.suggested.medium',
    small: 'models.suggested.small',
    pouf: 'models.suggested.pouf',
    chaise_longue: 'models.suggested.chaise_longue',
    chairs: 'models.suggested.chairs',
};

const BEDROOM_PIECES = [
    'models.suggested.bed',
    'models.suggested.wardrobe',
    'models.suggested.commode',
    'models.suggested.mirror',
    'models.suggested.nightstand',
] as const satisfies readonly TranslationKey[];

const DINING_PIECES = [
    'models.suggested.table',
    'models.suggested.chair',
    'models.suggested.buffet',
] as const satisfies readonly TranslationKey[];

/** Offered with every category, whatever it is. */
const COMMON_PIECES = [
    'models.suggested.pouf',
    'models.suggested.chairs',
] as const satisfies readonly TranslationKey[];

/**
 * The usual pieces to offer when a model has none yet, by what the category
 * makes (its layout), plus the dining set for dining rooms:
 * - a living room: one piece per size on offer (so the factory's grid counts
 *   them), named as usual ("3-seater sofa") or by the size's own name;
 * - a bedroom: bed, wardrobe, commode, mirror, nightstand;
 * - anything else: nothing of its own.
 * Every category also gets pouf and chairs, without repeating a name. Names
 * are in the user's language and stay editable.
 */
export function suggestedPiecesFor({
    categoryKey,
    layout,
    sizes,
    t,
}: {
    categoryKey: ProductCategory | null;
    layout: CatalogLayout;
    /** The sizes on offer. */
    sizes: readonly CatalogSize[];
    t: TranslateFn;
}): SuggestedPiece[] {
    const own: SuggestedPiece[] =
        layout === 'living_room'
            ? sizes.map((size) => ({
                  name: SIZE_SUGGESTIONS[size.key]
                      ? t(SIZE_SUGGESTIONS[size.key])
                      : size.name,
                  size_type: size.key,
              }))
            : (layout === 'bedroom'
                  ? BEDROOM_PIECES
                  : categoryKey === 'dining_rooms'
                    ? DINING_PIECES
                    : []
              ).map((key) => ({ name: t(key), size_type: null }));

    const known = new Set(own.map((piece) => piece.name));

    return [
        ...own,
        ...COMMON_PIECES.map((key) => ({
            name: t(key),
            size_type: null,
        })).filter((piece) => !known.has(piece.name)),
    ];
}

/**
 * Length and depth in centimetres as "280 × 95", or the one that is set; null
 * when neither is (the same as PrintFormat::measurements on the server).
 */
export function measurementsText(
    length: number | null | undefined,
    depth: number | null | undefined,
): string | null {
    const values = [length, depth].filter(
        (value): value is number => typeof value === 'number' && value > 0,
    );

    return values.length > 0 ? values.join(' × ') : null;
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
/** The model's name, or the supplier item's name when the item has no model of ours. */
export function displayItemName(item: ShowroomDisplayItem): string {
    return item.model?.name ?? item.supplier_item?.name ?? item.item_name ?? '';
}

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
