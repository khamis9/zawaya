import type { Locale } from '@/lib/i18n';
import type { Permission, RoleName } from '@/lib/permissions';

/** A phone number as the server presents it (see App\Support\Phone::present). */
export type PhoneValue = {
    /** Stored digits: 8-digit Lebanese national number or `+` and digits. */
    value: string;
    /** Display form, e.g. "03 123 456". */
    display: string;
    tel: string;
    whatsapp: string;
};

export type Reference = {
    id: number;
    name: string;
};

export type CustomerType = 'retail' | 'wholesale';

export type ProductCategory =
    | 'living_rooms'
    | 'bedrooms'
    | 'dining_rooms'
    | 'kitchens'
    | 'tables'
    | 'curtains'
    | 'other';

/** A stored photo and its conversions (App\Http\Resources\ImageResource). */
export type ImageValue = {
    id: number;
    name: string;
    thumb: string;
    medium: string;
    original: string;
};

export type LivingRoomSize =
    | 'large'
    | 'medium'
    | 'small'
    | 'pouf'
    | 'chaise_longue';

export type SaleUnit = 'set' | 'pieces';

export type DisplayStatus = 'on_display' | 'sold' | 'removed';

/** A model piece. `cost_price` is absent unless the user may see costs. */
export type FurnitureModelPiece = {
    id: number;
    name: string;
    size_type: LivingRoomSize | null;
    retail_price: string | null;
    wholesale_price: string | null;
    cost_price?: string | null;
    sort_order: number;
};

/** A catalog model. Cost fields are absent unless the user may see costs. */
export type FurnitureModel = {
    id: number;
    name: string;
    category: ProductCategory;
    description: string | null;
    set_retail_price: string | null;
    set_wholesale_price: string | null;
    set_cost_price?: string | null;
    /** Lowest piece retail price ("From $X"). */
    from_price?: string | null;
    pieces?: FurnitureModelPiece[];
    pieces_count?: number;
    is_active: boolean;
    photo: ImageValue | null;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type DisplayItemPiece = {
    id: number;
    piece_id: number | null;
    name: string;
    quantity: number;
};

export type ShowroomDisplayItem = {
    id: number;
    model?: {
        id: number;
        name: string;
        category: ProductCategory;
        set_retail_price: string | null;
        archived: boolean;
    };
    furniture_model_id: number;
    sale_unit: SaleUnit;
    pieces?: DisplayItemPiece[];
    color: string | null;
    price: string;
    /** yyyy-MM-dd */
    displayed_on: string;
    status: DisplayStatus;
    status_changed_on: string | null;
    notes: string | null;
    /** The item's own photo. */
    photo: ImageValue | null;
    /** The photo to show: the item's, or the model's. */
    image: ImageValue | null;
    image_source: 'item' | 'model' | null;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type Area = Reference & {
    customers_count?: number;
    suppliers_count?: number;
};

export type Customer = {
    id: number;
    name: string;
    phone: PhoneValue;
    phone_secondary: PhoneValue | null;
    area?: Reference;
    area_id: number;
    address: string | null;
    floor: string | null;
    type: CustomerType;
    company_name: string | null;
    notes: string | null;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type Supplier = {
    id: number;
    name: string;
    contact_person: string | null;
    phone: PhoneValue;
    phone_secondary: PhoneValue | null;
    area?: Reference | null;
    area_id: number | null;
    address: string | null;
    categories: ProductCategory[];
    categories_note: string | null;
    notes: string | null;
    is_active: boolean;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

/** A staff account as managed in Administration › Users. */
export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    phone: PhoneValue | null;
    role: RoleName | null;
    locale: Locale;
    is_active: boolean;
    two_factor_enabled: boolean;
    last_login_at: string | null;
    created_at: string;
    deleted_at: string | null;
    /** Whether this is the signed-in user's own account. */
    is_current: boolean;
};

export type RoleSummary = {
    id: number | null;
    name: RoleName;
    locked: boolean;
    users_count: number;
    permissions: Permission[];
};

export type ActivityChange = {
    field: string;
    /** The piece a change belongs to (catalog models). */
    piece: string | null;
    old: unknown;
    new: unknown;
};

export type ActivitySubjectType =
    | 'customer'
    | 'supplier'
    | 'user'
    | 'role'
    | 'area'
    | 'model'
    | 'display_item'
    | 'record';

export type ActivityEntry = {
    id: number;
    event: string | null;
    description: string;
    at: string;
    causer: Reference | null;
    subject: {
        type: ActivitySubjectType;
        id: number | string | null;
        label: string;
    } | null;
    changes: ActivityChange[];
    properties: {
        from?: string;
        customers?: number;
        suppliers?: number;
    };
};

/** A Laravel paginator serialised through an API resource collection. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        per_page: number;
        to: number | null;
        total: number;
        path: string;
    };
};

/** The list state echoed by App\Support\TableQuery::state(). */
export type TableState = {
    search: string;
    sort: string | null;
    direction: 'asc' | 'desc';
    /** Effective filters, defaults included. PHP sends `[]` when there are none. */
    filters: Record<string, string> | [];
    /** Filters applied when the URL doesn't set them (e.g. status "on_display"). */
    filter_defaults: Record<string, string> | [];
    per_page: number;
    per_page_options: number[];
    /** "grid" or "table" for lists that offer both. */
    view: string | null;
};
