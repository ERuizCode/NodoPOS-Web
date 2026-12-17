import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    permission?: string | string[];
    badge?: number | null;
    badgeLabel?: string;
};

export type NavGroup = {
    title?: string;
    icon?: LucideIcon;
    items: NavItem[];
};
