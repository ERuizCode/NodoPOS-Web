export type Store = {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    tax_id: string | null;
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
