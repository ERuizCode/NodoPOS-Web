import { Check, Clock, Truck, X } from '@lucide/vue';
import type { Component } from 'vue';

// Icon per record status, so a status never depends on its color alone.
const ICONS: Record<string, Component> = {
    completed: Check,
    recorded: Check,
    received: Check,
    applied: Check,
    cancelled: X,
    sent: Truck,
    open: Clock,
};

export const statusIcon = (status: string): Component | undefined =>
    ICONS[status];
