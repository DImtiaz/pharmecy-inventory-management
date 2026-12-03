export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
};

export type Option = { value: string; label: string };

export type IdName = { id: number; name: string };

export type UnitOption = { unit: 'box' | 'strip' | 'piece'; pieces: number };

export type MedicineRow = {
    id: number;
    brand_name: string;
    generic_name: string;
    strength: string | null;
    dosage_form: string;
    manufacturer: string | null;
    category: string | null;
    rack_location: string | null;
    reorder_level: number;
    latest_mrp: string;
    stock_qty: number;
    stock_text: string;
    prescription_required: boolean;
    controlled: boolean;
    is_active: boolean;
    is_low: boolean;
};

export type MedicineForm = {
    id?: number;
    brand_name: string;
    generic_name: string;
    strength: string;
    dosage_form: string;
    manufacturer_id: string;
    category_id: string;
    barcodes: string;
    rack_location: string;
    reorder_level: string;
    units_per_strip: string;
    strips_per_box: string;
    latest_mrp: string;
    prescription_required: boolean;
    controlled: boolean;
    is_active: boolean;
};

/** Result of the medicine search endpoint (POS / purchase autocomplete). */
export type MedicineSearchResult = {
    id: number;
    brand_name: string;
    generic_name: string;
    strength: string | null;
    dosage_form: string;
    piece_label: string;
    manufacturer: string | null;
    rack_location: string | null;
    latest_mrp: string;
    stock_qty: number;
    stock_text: string;
    prescription_required: boolean;
    controlled: boolean;
    units: UnitOption[];
    barcode_match: boolean;
};

export type BatchRow = {
    id: number;
    batch_no: string;
    expiry_date: string;
    mfg_date: string | null;
    mrp: string;
    purchase_price?: string;
    qty_on_hand: number;
    stock_text: string;
    days_to_expiry: number;
    is_expired: boolean;
    supplier?: string | null;
};

export type MovementRow = {
    id: number;
    created_at: string;
    type: string;
    type_label: string;
    quantity: number;
    balance_after: number;
    batch_no: string;
    reference: string | null;
    reference_url: string | null;
    user: string | null;
    note: string | null;
};

export type SupplierRow = {
    id: number;
    name: string;
    company: string | null;
    phone: string | null;
    address: string | null;
    due: string;
};

export type CustomerRow = {
    id: number;
    name: string;
    phone: string;
    address: string | null;
    due: string;
};
