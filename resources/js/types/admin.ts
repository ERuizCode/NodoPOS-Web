export type Store = {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    tax_id: string | null;
    legal_name?: string | null;
    tax_regime?: string | null;
    postal_code?: string | null;
    address: string | null;
    locale: string;
    active: boolean;
    registers_count?: number;
};

export type Register = {
    id: string;
    store_id?: string;
    store?: string;
    code: string;
    name: string;
    active: boolean;
};

export type UserListItem = {
    id: string;
    name: string;
    email: string;
    active: boolean;
    roles: string[];
    stores: string[];
    can_edit: boolean;
    can_delete: boolean;
};

export type UserForm = {
    id: string;
    name: string;
    email: string;
    locale: string | null;
    active: boolean;
    has_pin: boolean;
    roles: string[];
    stores: string[];
};

export type OpenRegister = {
    id: string;
    name: string;
    can_close: boolean;
};

export type RoleOption = {
    name: string;
    label: string;
};

export type RoleListItem = {
    id: string;
    name: string;
    label: string;
    is_base: boolean;
    users_count: number;
    permissions_count: number;
    can_edit: boolean;
    can_delete: boolean;
};

export type RoleForm = {
    id: string;
    name: string;
    label: string;
    is_base: boolean;
    permissions: string[];
};

export type PermissionModule = {
    key: string;
    label: string;
    permissions: { name: string; label: string }[];
};

export type DeviceRow = {
    id: string;
    name: string;
    store: string;
    register: string;
    paired_at: string | null;
    last_synced_at: string | null;
    last_used_at: string | null;
    revoked: boolean;
};

export type PendingPairingCode = {
    id: string;
    store: string;
    register: string;
    expires_at: string;
    created_by: string;
};

export type PairableRegister = {
    id: string;
    label: string;
    has_active_device: boolean;
};

export type PairingCodeFlash = {
    code: string;
    register: string;
    expires_at: string;
};
