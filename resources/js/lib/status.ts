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

const DONE = ['completed', 'recorded', 'received', 'applied'];
const PENDING = ['open', 'sent'];

// Fixed green/red/amber per status, independent of the accent color.
export const statusVariant = (
    status: string,
): 'success' | 'destructive' | 'warning' | 'secondary' =>
    DONE.includes(status)
        ? 'success'
        : status === 'cancelled'
          ? 'destructive'
          : PENDING.includes(status)
            ? 'warning'
            : 'secondary';
