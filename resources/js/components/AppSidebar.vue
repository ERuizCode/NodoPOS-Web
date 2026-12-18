<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    BarChart3,
    Boxes,
    Building2,
    ClipboardCheck,
    Info,
    LayoutGrid,
    Package,
    PackagePlus,
    Receipt,
    Settings,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    Store,
    Tags,
    Truck,
    UserCog,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import ProductController from '@/actions/App/Http/Controllers/Admin/ProductController';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import StoreController from '@/actions/App/Http/Controllers/Admin/StoreController';
import SupplierController from '@/actions/App/Http/Controllers/Admin/SupplierController';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import InventoryCountController from '@/actions/App/Http/Controllers/InventoryCountController';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import PosController from '@/actions/App/Http/Controllers/PosController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import ReportController from '@/actions/App/Http/Controllers/ReportController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarTrigger,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { about, dashboard } from '@/routes';
import type { NavGroup, NavItem } from '@/types';

const mainNavGroups: NavGroup[] = [
    {
        items: [
            { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
        ],
    },
    {
        title: 'nav.group_sales',
        icon: ShoppingCart,
        items: [
            {
                title: 'pos.title',
                href: PosController.index(),
                icon: ShoppingCart,
                permission: 'sell',
            },
            {
                title: 'register_sessions.title',
                href: RegisterSessionController.show(),
                icon: Wallet,
                permission: ['open register', 'close register'],
            },
            {
                title: 'sales.title',
                href: SaleController.index(),
                icon: Receipt,
                permission: [
                    'sell',
                    'cancel sales',
                    'reprint receipts',
                    'return sales',
                ],
            },
            {
                title: 'reports.title',
                href: ReportController.index(),
                icon: BarChart3,
                permission: 'view reports',
            },
        ],
    },
    {
        title: 'nav.group_inventory',
        icon: Boxes,
        items: [
            {
                title: 'inventory.title',
                href: InventoryController.index(),
                icon: Boxes,
                permission: 'view inventory',
            },
            {
                title: 'purchases.title',
                href: PurchaseController.index(),
                icon: PackagePlus,
                permission: 'record stock entries',
            },
            {
                title: 'inventory_counts.title',
                href: InventoryCountController.index(),
                icon: ClipboardCheck,
                permission: 'adjust inventory',
            },
            {
                title: 'transfers.title',
                href: StockTransferController.index(),
                icon: ArrowLeftRight,
                permission: 'transfer stock',
            },
        ],
    },
    {
        title: 'nav.group_catalog',
        icon: Package,
        items: [
            {
                title: 'nav.products',
                href: ProductController.index(),
                icon: Package,
                permission: 'manage products',
            },
            {
                title: 'nav.categories',
                href: CategoryController.index(),
                icon: Tags,
                permission: 'manage products',
            },
            {
                title: 'nav.customers',
                href: CustomerController.index(),
                icon: Users,
                permission: 'manage customers',
            },
            {
                title: 'nav.suppliers',
                href: SupplierController.index(),
                icon: Truck,
                permission: 'manage suppliers',
            },
        ],
    },
    {
        title: 'nav.group_admin',
        icon: Settings2,
        items: [
            {
                title: 'nav.stores',
                href: StoreController.index(),
                icon: Store,
                // Registers and devices are tabs of this section.
                permission: [
                    'manage stores',
                    'manage registers',
                    'pair devices',
                ],
            },
            {
                title: 'nav.users',
                href: UserController.index(),
                icon: UserCog,
                permission: 'manage users',
            },
            {
                title: 'nav.roles',
                href: RoleController.index(),
                icon: ShieldCheck,
                permission: 'manage roles',
            },
        ],
    },
    {
        title: 'nav.group_settings',
        icon: Settings,
        items: [
            {
                title: 'nav.business',
                href: SettingsController.edit(),
                icon: Building2,
                permission: 'manage settings',
            },
        ],
    },
];

const page = usePage();

const visibleGroups = computed(() =>
    mainNavGroups
        .map((group) => ({
            ...group,
            items: group.items
                .filter(
                    (item) =>
                        !item.permission ||
                        [item.permission]
                            .flat()
                            .some((permission) =>
                                page.props.auth.can.includes(permission),
                            ),
                )
                .map((item) =>
                    item.title === 'inventory.title'
                        ? {
                              ...item,
                              badge: page.props.lowStock,
                              badgeLabel: 'inventory.low',
                          }
                        : item,
                ),
        }))
        .filter((group) => group.items.length > 0),
);

const footerNavItems: NavItem[] = [
    {
        title: 'nav.about',
        href: about(),
        icon: Info,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu
                class="flex-row items-center group-data-[collapsible=icon]:flex-col"
            >
                <SidebarMenuItem class="min-w-0 flex-1">
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <!-- Desktop collapse toggle; phones open the menu from the top strip. -->
                <SidebarMenuItem class="hidden md:block">
                    <SidebarTrigger />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="visibleGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <Link
                :href="about()"
                class="px-2 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden hover:text-foreground"
            >
                {{ $t('powered_by') }}
            </Link>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
