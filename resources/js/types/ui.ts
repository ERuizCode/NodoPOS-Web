export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

/** Effective look of the current user; accents are a preset name or a #rrggbb hex (tabs_accent may be "same"). */
export type AppearancePrefs = {
    theme: Appearance;
    accent: string;
    tabs_accent: string;
    radius: 'sharp' | 'soft' | 'round';
    text_size: 'small' | 'normal' | 'large' | 'xlarge';
    density: 'compact' | 'normal' | 'comfortable';
    sidebar: 'expanded' | 'icons';
    font: 'normal' | 'legible' | 'dyslexic';
    spacing: 'normal' | 'wide';
    contrast: 'normal' | 'high';
    motion: 'system' | 'reduce';
    focus: 'normal' | 'strong';
    targets: 'normal' | 'large';
};

export type Branding = {
    name: string;
    logo_type: 'nodopos' | 'initials' | 'icon' | 'image';
    logo_url: string | null;
    initials: string;
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};
