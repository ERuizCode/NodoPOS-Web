import { Package, Settings2, ShoppingCart, Truck, Undo2 } from '@lucide/vue';
import type { Component } from 'vue';

// Icon per inventory movement type, shown next to its name.
export const MOVEMENT_ICONS: Record<string, Component> = {
    receipt: Package,
    sale: ShoppingCart,
    adjustment: Settings2,
    return: Undo2,
    transfer: Truck,
};
