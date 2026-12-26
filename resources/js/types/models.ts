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

/** The key of a managed category (see CatalogList), e.g. 'living_rooms'. */
export type ProductCategory = string;

/** A stored photo and its conversions (App\Http\Resources\ImageResource). */
export type ImageValue = {
    id: number;
    name: string;
    thumb: string;
    medium: string;
    original: string;
};

/** The key of a managed living-room size (see CatalogList), e.g. 'large'. */
export type LivingRoomSize = string;

export type PieceSide = 'left' | 'right';

/** What a production order's rows are laid out as; a category's "layout". */
export type CatalogLayout = 'living_room' | 'bedroom' | 'generic';

/** A category as the pages need it (the shared `catalog` prop, names in the user's language). */
export type CatalogCategory = {
    key: ProductCategory;
    name: string;
    layout: CatalogLayout;
    archived: boolean;
};

/** A living-room size as the pages need it. */
export type CatalogSize = {
    key: LivingRoomSize;
    name: string;
    has_side: boolean;
    archived: boolean;
};

/** The managed lists (shared prop `catalog`), in the order they are listed. */
export type Catalog = {
    categories: CatalogCategory[];
    sizes: CatalogSize[];
};

/** A category or size as Settings manages it (both names, usage). */
export type ManagedCatalogEntry = {
    id: number;
    key: string;
    name: string;
    name_ar: string;
    name_en: string | null;
    archived: boolean;
    in_use: boolean;
};

export type ManagedCategory = ManagedCatalogEntry & { layout: CatalogLayout };

export type ManagedSize = ManagedCatalogEntry & { has_side: boolean };

export type SaleUnit = 'set' | 'pieces';

export type LineSource = 'factory' | 'supplier' | 'mixed';

/** Where a preform line went (`LineDestinations`). */
export type LineDestination = {
    kind: 'factory' | 'supplier';
    order_id: number | null;
    supplier: string | null;
    state: 'missing' | 'draft' | 'not_sent' | 'sent' | 'arrived' | 'delivered';
    sent_on: string | null;
};

/** What a preform line offers a new supplier order (`SupplierPrefill`). */
export type SupplierPrefillLine = {
    preform_line_id: number;
    name: string;
    quantity: number;
    details: string;
    source: LineSource;
    ordered: boolean;
    photos: number;
};

export type SupplierItem = {
    id: number;
    supplier_id: number;
    supplier?: { id: number; name: string };
    name: string;
    category: string | null;
    description: string | null;
    /** Absent for people who may not see it. */
    buy_price?: string | null;
    wholesale_price?: string | null;
    retail_price?: string | null;
    archived_at: string | null;
    images?: ImageValue[];
};

export type DisplayStatus = 'on_display' | 'sold' | 'removed';

/** How a showroom item was sold. */
export type SaleChannel = 'retail' | 'wholesale';

/**
 * A model piece. The retail and wholesale prices are absent without
 * `models.view`, `cost_price` unless the user may see costs.
 */
export type FurnitureModelPiece = {
    id: number;
    name: string;
    size_type: LivingRoomSize | null;
    length_cm?: number | null;
    depth_cm?: number | null;
    retail_price?: string | null;
    wholesale_price?: string | null;
    cost_price?: string | null;
    sort_order: number;
};

/**
 * A catalog model. Price fields are absent without `models.view`, cost fields
 * unless the user may see costs.
 */
export type FurnitureModel = {
    id: number;
    name: string;
    category: ProductCategory;
    description: string | null;
    /** Whether it sells as a full set. */
    sells_set: boolean;
    set_retail_price?: string | null;
    set_wholesale_price?: string | null;
    set_cost_price?: string | null;
    /**
     * The one price shown everywhere: the set retail price, else the sum of
     * the pieces' retail prices. Only sent with the pieces.
     */
    price?: string | null;
    /** The same rule for wholesale (falls back to retail). */
    wholesale_price?: string | null;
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
    /** The model the piece belongs to (it can differ from the item's model). */
    model_id?: number | null;
    model_name?: string | null;
};

export type ShowroomDisplayItem = {
    id: number;
    /** Null for a supplier's item (see `supplier_item`). */
    model?: {
        id: number;
        name: string;
        category: ProductCategory;
        archived: boolean;
    } | null;
    furniture_model_id: number | null;
    /** A free name, for an item with no model and no supplier item (stock put in the showroom). */
    item_name?: string | null;
    /** How many are on display (price and pieces are per unit). */
    quantity: number;
    /** The supplier's item it was made from, when it has no model of ours. */
    supplier_item?: {
        id: number;
        name: string;
        supplier: { name: string | null };
    } | null;
    sale_unit: SaleUnit;
    pieces?: DisplayItemPiece[];
    color: string | null;
    /** Absent without `models.view`. */
    price?: string;
    /** yyyy-MM-dd */
    displayed_on: string;
    status: DisplayStatus;
    status_changed_on: string | null;
    /** Retail or wholesale, once sold. */
    sale_channel?: SaleChannel | null;
    /** Who bought it (and on which preform), once sold. */
    sold_customer?: Reference | null;
    sold_preform?: { id: number; number: number } | null;
    /** The ready-stock item made when it moved to the warehouse ("removed"). */
    stock_item?: { id: number; name: string; status: StockStatus } | null;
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

export type PreformStatus = 'active' | 'pending' | 'archived' | 'cancelled';

export type DiscountType = 'amount' | 'percent';

export type PaymentMethod = 'cash' | 'whish';

export type PreformLinePiece = {
    id: number;
    piece_id: number | null;
    /** The model the piece belongs to (a line can hold several models' pieces). */
    model_id?: number | null;
    name: string;
    size_type: LivingRoomSize | null;
    quantity: number;
    unit_price: string;
    line_total: string;
};

export type PreformLine = {
    id: number;
    type: 'catalog' | 'custom';
    furniture_model_id: number | null;
    item_name: string;
    category: ProductCategory | null;
    sale_unit: SaleUnit | null;
    source: LineSource;
    /** Only on the preform page. */
    destinations?: LineDestination[];
    color: string | null;
    notes: string | null;
    remarks: string | null;
    quantity: number;
    /** Absent for the factory's view (see Preform). */
    unit_price?: string | null;
    line_total?: string;
    pieces?: PreformLinePiece[];
    photo: ImageValue | null;
    /** The line's own photos (details, measurements). */
    images?: ImageValue[];
    has_production_order?: boolean;
};

export type Preform = {
    id: number;
    number: number;
    status: PreformStatus;
    editable: boolean;
    customer?: Customer;
    customer_id: number;
    seller?: Reference;
    seller_id: number;
    /** yyyy-MM-dd */
    order_date: string;
    /** yyyy-MM-dd */
    delivery_date: string;
    notes: string | null;
    /** Money figures are absent for the factory's view (no preforms.view or the factory role). */
    subtotal?: string;
    discount_type: DiscountType | null;
    discount_value: string | null;
    discount_amount?: string;
    total?: string;
    paid?: string;
    remaining?: string;
    /**
     * Paid on a cancelled preform, not yet refunded or moved. Absent without
     * `customer_accounts.view`.
     */
    held?: string;
    /** Where the preform's orders are (null: no order yet, or no longer waiting for delivery). */
    warehouse_progress: WarehouseProgress;
    lines?: PreformLine[];
    cancel_reason: string | null;
    cancelled_at: string | null;
    cancelled_by?: Reference | null;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type PaymentKind =
    | 'first_payment'
    | 'installment'
    | 'refund'
    | 'transfer_out'
    | 'transfer_in';

export type Payment = {
    id: number;
    kind: PaymentKind;
    amount: string;
    /** Null for a transfer between preforms. */
    method: PaymentMethod | null;
    /** yyyy-MM-dd */
    paid_on: string;
    received_by?: Reference | null;
    note: string | null;
    /** Absent without `customer_accounts.view`. */
    receipt_number?: number | null;
    /** Shared by the parts of one pay on account. Absent like the number. */
    account_payment_id?: string | null;
    has_receipt: boolean;
    voided_at: string | null;
    voided_by?: Reference | null;
    void_reason: string | null;
    preform_id: number;
    preform_number?: number;
    /** The other preform of a transfer. */
    related_preform_number?: number | null;
};

/** One row of the customer accounts list. */
export type CustomerAccountRow = {
    id: number;
    name: string;
    phone: PhoneValue | null;
    area?: string;
    type: CustomerType;
    archived: boolean;
    ordered: string;
    paid: string;
    remaining: string;
    held: string;
    /** yyyy-MM-dd */
    last_payment_on: string | null;
    /** The earliest promised payment among preforms that still owe, yyyy-MM-dd. */
    next_payment_on: string | null;
};

export type AccountPreform = {
    id: number;
    number: number;
    status: PreformStatus;
    /** yyyy-MM-dd */
    order_date: string;
    /** yyyy-MM-dd */
    delivery_date: string;
    total: string;
    paid: string;
    remaining: string;
    held: string;
    /** yyyy-MM-dd */
    next_payment_on: string | null;
    accepts_payments: boolean;
};

export type LedgerEntryType =
    | 'preform_created'
    | 'preform_cancelled'
    | 'payment'
    | 'refund'
    | 'transfer';

export type LedgerEntry = {
    /** yyyy-MM-dd */
    date: string;
    type: LedgerEntryType;
    preform_id: number;
    preform_number: number;
    other_number: number | null;
    kind: PaymentKind | null;
    method: PaymentMethod | null;
    note: string | null;
    amount: string | null;
    /** Signed; null when the entry charges nothing. */
    charge: string | null;
    /** Signed (a refund is negative); null when nothing was paid. */
    payment: string | null;
    balance: string;
    voided: boolean;
    void_reason: string | null;
    payment_id: number | null;
    receipt_number: number | null;
};

export type CustomerAccount = {
    summary: { ordered: string; paid: string; remaining: string; held: string };
    preforms: AccountPreform[];
    entries: LedgerEntry[];
    payments: Payment[];
};

export type ProductionOrderType = 'living_room' | 'bedroom' | 'generic';

export type ProductionOrderStatus = 'draft' | 'sent' | 'cancelled';

export type ProductionOrderItem = {
    id: number;
    name: string | null;
    size_type: LivingRoomSize | null;
    length_cm: number | null;
    depth_cm: number | null;
    side: PieceSide | null;
    quantity: number;
    notes: string | null;
    images: ImageValue[];
};

/** What the factory sees of an order: no prices, no preform, no payments. */
export type FactoryProductionOrder = {
    id: number;
    status: ProductionOrderStatus;
    type: ProductionOrderType;
    model_name: string;
    color: string | null;
    details: string | null;
    remarks: string | null;
    items?: ProductionOrderItem[];
    images?: ImageValue[];
    /** Where its goods are: waiting, in the warehouse, delivered. */
    warehouse: OrderWarehouse;
    preform_number: number | null;
    customer_name: string | null;
    customer_area: string | null;
    customer_address: string | null;
    customer_floor: string | null;
    order_date: string | null;
    delivery_date: string | null;
    sent_at: string | null;
    updated_after_sending_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
};

/** How the preform line differs from when the order was last checked. */
export type ReviewChange = {
    kind:
        | 'name'
        | 'layout'
        | 'color'
        | 'details'
        | 'remarks'
        | 'quantity'
        | 'sale_unit'
        | 'piece_added'
        | 'piece_removed'
        | 'piece_quantity'
        | 'photos_added'
        | 'photos_removed';
    name?: string;
    old?: number | string | null;
    new?: number | string | null;
};

/** A production order as the showroom sees it. */
export type ProductionOrder = FactoryProductionOrder & {
    editable: boolean;
    /** Set while the preform line changed after the order was made. */
    review: { flagged_at: string; changes: ReviewChange[] } | null;
    warehouse_note: string | null;
    warehouse_arrived_by?: string | null;
    warehouse_delivered_by?: string | null;
    preform_id: number;
    preform_line_id: number | null;
    /** Showroom only. */
    line_source?: LineSource | null;
    mixed_line_reminder?: boolean;
    customer_id: number;
    customer_phone: PhoneValue | null;
    sent_by?: Reference | null;
    created_by?: Reference | null;
    created_at: string;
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
    /** What we owe them (only with supplier_orders.view). */
    balance?: string;
    created_by?: Reference | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type MaritalStatus = 'single' | 'married' | 'divorced' | 'widowed';

export type Employee = {
    id: number;
    full_name: string;
    father_name: string | null;
    mother_name: string | null;
    phone: PhoneValue;
    phone_secondary: PhoneValue | null;
    address: string | null;
    marital_status: MaritalStatus | null;
    /** Only sent with employees.manage. */
    salary?: string | null;
    previous_workplace: string | null;
    notes: string | null;
    is_active: boolean;
    images?: ImageValue[];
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
    /** Null when the password was set before this was recorded. */
    password_changed_at: string | null;
    password_changed_by: Reference | null;
    /** Whether this is the signed-in user's own account. */
    is_current: boolean;
    /** Only administrators manage administrator accounts. */
    can_manage: boolean;
    /** The viewer may "Log in as" this account. */
    can_impersonate: boolean;
};

/** What Password::defaults() asks for (App\Support\PasswordRules). */
export type PasswordRules = {
    min: number;
    mixed_case: boolean;
    letters: boolean;
    numbers: boolean;
    symbols: boolean;
    uncompromised: boolean;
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
    | 'employee'
    | 'supplier_item'
    | 'user'
    | 'role'
    | 'area'
    | 'model'
    | 'display_item'
    | 'preform'
    | 'production_order'
    | 'payment'
    | 'supplier_order'
    | 'supplier_payment'
    | 'stock_item'
    | 'maintenance'
    | 'weekly_plan'
    | 'settings'
    | 'record';

export type ActivityEntry = {
    id: number;
    event: string | null;
    description: string;
    at: string;
    causer: Reference | null;
    /** The administrator who did it while logged in as the causer. */
    impersonated_by: Reference | null;
    subject: {
        type: ActivitySubjectType;
        id: number | string | null;
        label: string;
    } | null;
    changes: ActivityChange[];
    properties: {
        from?: string;
        to?: string;
        /** "#12", on a customer's "preform moved" entries. */
        preform?: string;
        customers?: number;
        suppliers?: number;
        note?: string | null;
    };
};

/** Administration › Settings (administrators only). */
export type SystemSettings = {
    shop_name_ar: string | null;
    shop_name_en: string | null;
    /** Up to three, formatted for display. */
    phones: string[];
    address_ar: string | null;
    address_en: string | null;
    footer_note: string | null;
    /** What a document prints in when no language is chosen. */
    default_print_language: 'ar' | 'en';
    /** Prefills a new preform's delivery date; 0 for none. */
    default_delivery_lead_days: number;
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
    /** The optional columns switched on (lists that offer some). */
    columns: string[];
};

/** A preform line in a few words (App\Support\LineSummary). */
export type LineSummary = {
    name: string;
    kind: 'set' | 'pieces' | 'custom';
    quantity: number;
    pieces: { name: string; quantity: number }[];
    color: string | null;
};

/** One row of the showroom orders log. */
export type ShowroomOrder = {
    id: number;
    number: number;
    status: PreformStatus;
    customer_name: string;
    phone: PhoneValue | null;
    area: string;
    /** yyyy-MM-dd */
    order_date: string;
    /** yyyy-MM-dd */
    delivery_date: string;
    lines: LineSummary[];
    /** Where each line went, indexed like `lines`. */
    destinations: LineDestination[][];
};

/** One delivery on the schedule. `remaining` is absent without preforms.view. */
export type Delivery = {
    id: number;
    number: number;
    customer_name: string;
    phone: PhoneValue | null;
    area: string;
    address: string | null;
    floor: string | null;
    /** yyyy-MM-dd */
    order_date: string;
    /** yyyy-MM-dd */
    delivery_date: string;
    lines: LineSummary[];
    note: string | null;
    warehouse_progress: WarehouseProgress;
    remaining?: string;
};

export type DeliveryDay = {
    /** yyyy-MM-dd */
    date: string;
    deliveries: Delivery[];
};

export type SupplierOrderStatus = 'ordered' | 'received' | 'cancelled';

export type SupplierPaymentMethod = 'cash' | 'whish' | 'other';

export type SupplierOrderLine = {
    id: number;
    description: string;
    details: string | null;
    quantity: number;
    /** Unknown until entered. */
    unit_price: string | null;
    line_total: string;
    preform_line_id: number | null;
    supplier_item_id: number | null;
    supplier_item: Reference | null;
    images: ImageValue[];
};

/** An order placed with an outside supplier, with its prices. */
export type SupplierOrder = {
    id: number;
    /** "#12" */
    number: string;
    supplier?: Reference;
    supplier_id: number;
    customer?: Customer | null;
    customer_id: number | null;
    preform?: { id: number; number: number; customer_id: number } | null;
    preform_id: number | null;
    /** yyyy-MM-dd */
    ordered_on: string;
    expected_on: string | null;
    received_on: string | null;
    /** When it came, else when it is expected. */
    receipt_date: string | null;
    voucher_number: string | null;
    notes: string | null;
    total: string;
    status: SupplierOrderStatus;
    /** Null: not sent to the supplier yet. */
    sent_at: string | null;
    sent_by?: Reference | null;
    updated_after_sending_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    lines?: SupplierOrderLine[];
    /** The lines and notes in a few words. */
    details?: string;
    editable: boolean;
    can_receive: boolean;
    can_cancel: boolean;
    can_undo_receipt: boolean;
    can_delete: boolean;
    /** Where the goods are, for an order linked to a preform. */
    warehouse: OrderWarehouse;
    created_by?: Reference | null;
    created_at: string;
    deleted_at: string | null;
};

/** What the preform page shows of an order placed for it: no prices. */
export type PreformSupplierOrder = {
    id: number;
    number: string;
    supplier: string;
    status: SupplierOrderStatus;
    ordered_on: string;
    expected_on: string | null;
    received_on: string | null;
    warehouse_state: WarehouseState;
    /** yyyy-MM-dd when sent to the supplier. */
    sent_on: string | null;
    items: string[];
};

export type SupplierPayment = {
    id: number;
    amount: string;
    method: SupplierPaymentMethod;
    method_note: string | null;
    /** yyyy-MM-dd */
    paid_on: string;
    note: string | null;
    is_advance: boolean;
    paid_by?: Reference | null;
    voided_at: string | null;
    voided_by?: Reference | null;
    void_reason: string | null;
};

export type SupplierLedgerEntryType =
    | 'order_placed'
    | 'order_cancelled'
    | 'payment';

export type SupplierLedgerEntry = {
    /** yyyy-MM-dd */
    date: string;
    type: SupplierLedgerEntryType;
    order_id: number | null;
    order_number: string | null;
    voucher_number: string | null;
    method: SupplierPaymentMethod | null;
    method_note: string | null;
    note: string | null;
    is_advance: boolean;
    amount: string;
    /** Signed (a cancellation is negative); null for a payment. */
    charge: string | null;
    payment: string | null;
    balance: string;
    voided: boolean;
    void_reason: string | null;
    payment_id: number | null;
};

export type SupplierAccount = {
    summary: { ordered: string; paid: string; balance: string };
    orders: SupplierOrder[];
    entries: SupplierLedgerEntry[];
    payments: SupplierPayment[];
};

/** A preform as the preform picker lists it. */
export type PreformOption = {
    id: number;
    number: number;
    status?: PreformStatus;
    customer_id: number;
    customer_name: string;
    /** yyyy-MM-dd; unknown when built from an existing order. */
    delivery_date?: string;
};

export type WarehouseState =
    | 'waiting'
    | 'arrived'
    | 'delivered'
    | 'delivered_directly';

/** A preform's orders in the warehouse: ready for delivery, partly arrived or waiting. */
export type WarehouseProgress = {
    state: 'ready' | 'partly' | 'waiting' | null;
    complete: number;
    total: number;
};

/** Where one order's goods are, on the order's own page. */
export type OrderWarehouse = {
    state: WarehouseState;
    /** yyyy-MM-dd */
    arrived_on: string | null;
    /** yyyy-MM-dd */
    delivered_on: string | null;
    note?: string | null;
    /** The viewer may press the warehouse buttons and the order allows it. */
    can_change: boolean;
};

/**
 * One order on the warehouse list (form 07): a production order or a supplier
 * order for a preform. No prices, payments or phone numbers: the factory can
 * see the warehouse too (and never gets supplier orders).
 */
export type WarehouseOrder = {
    key: string;
    /** The order's own id, within its kind. */
    id: number;
    kind: 'production' | 'supplier';
    order_id: number;
    /** The model (production) or the supplier. */
    label: string | null;
    items: string[];
    state: WarehouseState;
    /** yyyy-MM-dd */
    arrived_on: string | null;
    delivered_on: string | null;
    arrived_by: string | null;
    delivered_by: string | null;
    note: string | null;
    /** Null in the factory view, which has no preform pages. */
    preform_id: number | null;
    preform_number: number;
    customer_name: string;
    area: string;
    /** yyyy-MM-dd */
    delivery_date: string;
    /** Arrived, and every order of the preform is in. */
    ready: boolean;
    progress: { complete: number; total: number };
    /** The delivery date has passed. */
    overdue: boolean;
    can_open_order: boolean;
    can_change: boolean;
};

export type WarehouseSummary = {
    in_warehouse: number;
    ready: number;
    count: number;
    late: number;
};

export type StockStatus = 'in_stock' | 'sold' | 'removed';

export type StockKind = 'showroom_stock' | 'customer_goods';

export type StockPiece = {
    id?: number;
    furniture_model_piece_id: number | null;
    name: string;
    size_type: string | null;
    side: PieceSide | null;
    quantity: number;
    length_cm: number | null;
    depth_cm: number | null;
};

/** Goods in the warehouse: showroom stock, or goods that belong to a customer. */
export type StockItem = {
    id: number;
    kind: StockKind;
    customer?: Reference | null;
    customer_id: number | null;
    preform?: { id: number; number: number } | null;
    preform_id: number | null;
    reason: string | null;
    furniture_model_id: number | null;
    model?: { id: number; name: string; archived: boolean } | null;
    name: string;
    category: string | null;
    quantity: number;
    pieces?: StockPiece[];
    color: string | null;
    /** Only with `models.view`. */
    sale_price?: string | null;
    /** Only with `models.view_cost`. */
    cost_price?: string | null;
    /** yyyy-MM-dd */
    stocked_on: string;
    location: string | null;
    notes: string | null;
    status: StockStatus;
    status_changed_on: string | null;
    status_note: string | null;
    sold_preform?: { id: number; number: number } | null;
    /** The showroom display item this stock came from, when it left the floor. */
    showroom_display_item?: {
        id: number;
        name: string;
        status: DisplayStatus;
    } | null;
    images: ImageValue[];
    /** The item's first photo, else its model's. */
    image: ImageValue | null;
    image_source: 'item' | 'model' | null;
    created_by?: Reference | null;
    created_at: string;
    deleted_at: string | null;
};

export type StockTotals = {
    items: number;
    units: number;
    sale_value?: string;
    cost_value?: string;
};

export type MaintenanceStatus = 'open' | 'scheduled' | 'done' | 'cancelled';

/** An after-sales request. There is no cost: repairs are on the business. */
export type MaintenanceRequest = {
    id: number;
    customer_id: number;
    customer?: {
        id: number;
        name: string;
        phone: PhoneValue | null;
        area: string | null;
        address: string | null;
        floor: string | null;
        archived: boolean;
    };
    preform_id: number | null;
    preform?: { id: number; number: number; customer_id: number } | null;
    /** yyyy-MM-dd */
    requested_on: string;
    /** yyyy-MM-dd: the day the team goes to the customer. */
    visit_on: string | null;
    details: string;
    handled_by: string | null;
    status: MaintenanceStatus;
    completed_on: string | null;
    resolution_note: string | null;
    cancel_reason: string | null;
    images?: ImageValue[];
    editable: boolean;
    created_by?: Reference | null;
    created_at: string;
    deleted_at: string | null;
};

/** The modules the top bar's search looks in (App\Support\GlobalSearch). */
export type SearchGroupKey =
    | 'preforms'
    | 'customers'
    | 'models'
    | 'suppliers'
    | 'production_orders'
    | 'maintenance';

/**
 * One match: a whitelist of display fields. Money is only present where the
 * user may see it (see GlobalSearch); costs never are. Which fields come
 * depends on the module.
 */
export type SearchItem = {
    id: number;
    title: string;
    subtitle?: string | null;
    /** Display form, "03 123 456". */
    phone?: string | null;
    /** Preform number, on production orders. */
    number?: number;
    /** A preform, production order or maintenance status. */
    status?: string;
    /** yyyy-MM-dd: the delivery date of a preform, the request date of maintenance. */
    date?: string;
    /** A model's category. */
    category?: ProductCategory;
    /** A model's thumbnail URL. */
    photo?: string | null;
    /** A model's one price (never a cost). */
    price?: string | null;
    /** A preform's total and what is still owed: only with preforms.view. */
    total?: string;
    remaining?: string;
    /** A customer's balance (customer_accounts.view) or a supplier's (supplier_orders.view). */
    balance?: string;
    url: string;
};

export type SearchGroup = {
    key: SearchGroupKey;
    items: SearchItem[];
    has_more: boolean;
    /** The module's list with this search applied. */
    see_all_url: string;
};

/** Where a line's own cost came from (`App\Enums\CostSource`). */
export type CostSource = 'catalog' | 'estimated' | 'manual';

/** One row of the profits list. Only sent with `profits.view`. */
export type ProfitRow = {
    id: number;
    number: number;
    customer: { id: number; name: string };
    seller: string | null;
    order_date: string;
    status: PreformStatus;
    total: string;
    cost: string;
    profit: string;
    percent: number | null;
    missing_cost: boolean;
};

/** One line of a preform's profit page. */
export type ProfitLine = {
    id: number;
    summary: LineSummary;
    source: LineSource;
    sale: string;
    discount_share: string;
    net: string;
    has_own_cost: boolean;
    own_cost: string | null;
    cost_source: CostSource | null;
    cost_incomplete: boolean;
    own_cost_missing: boolean;
    cost_stale: boolean;
    is_custom: boolean;
    has_supplier_cost: boolean;
    supplier_cost: string | null;
    supplier_cost_missing: boolean;
    supplier_orders: {
        line_id: number;
        order_id: number;
        supplier: string | null;
        amount: string;
        unpriced: boolean;
    }[];
    cost: string;
    profit: string;
    percent: number | null;
};

export type PreformProfit = ProfitRow & {
    subtotal: string;
    discount: string;
    lines: ProfitLine[];
    /** Supplier order lines for this preform that are linked to none of its lines. */
    other_supplier_costs: {
        amount: string;
        orders: {
            order_id: number;
            supplier: string | null;
            amount: string;
            unpriced: boolean;
        }[];
    } | null;
};

export type CashBoxEntryType =
    | 'opening_balance'
    | 'deposit'
    | 'expense'
    | 'advance'
    | 'advance_return'
    | 'adjustment';

/** One line of the cash box log (automatic or manual). */
export type CashBoxRow = {
    key: string;
    source: 'customer_payment' | 'refund' | 'supplier_payment' | 'entry';
    /** customer_payment, refund, supplier_payment or a CashBoxEntryType. */
    type: string;
    id: number;
    /** yyyy-MM-dd */
    date: string;
    direction: 'in' | 'out';
    method: 'cash' | 'whish';
    amount: string;
    party: string | null;
    /** A preform number, or an expense category. */
    detail: string | null;
    employee_id: number | null;
    note: string | null;
    voided: boolean;
    void_reason: string | null;
    link: string | null;
    voucher_url: string | null;
    can_void: boolean;
};

/** An advance (سلفة) with what was returned and what is still open. */
export type CashAdvance = {
    id: number;
    employee_id: number;
    employee_name: string;
    date: string;
    method: 'cash' | 'whish';
    amount: string;
    returned: string;
    open: string;
    note: string | null;
};

/** A closed day of the cash box: the count against what the ledger expected. */
export type CashBoxClosing = {
    id: number;
    date: string;
    expected_cash: string;
    counted_cash: string;
    difference: string;
    whish_balance: string;
    note: string | null;
    closed_by: string | null;
    report_url: string;
};
