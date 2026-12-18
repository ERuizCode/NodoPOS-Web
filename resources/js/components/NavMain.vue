<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavGroup } from '@/types';

defineProps<{
    groups: NavGroup[];
}>();

const { isCurrentUrl } = useCurrentUrl();
const { state, isMobile } = useSidebar();

// Open flyout by group title; hover opens it, click/keyboard toggle via the menu.
const openGroup = ref<string | null>(null);
let closeTimer: ReturnType<typeof setTimeout> | undefined;

const hoverOpen = (title?: string) => {
    clearTimeout(closeTimer);
    openGroup.value = title ?? null;
};
const hoverClose = () => {
    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => (openGroup.value = null), 150);
};

// Safe triangle (ics.media/en/entry/260803): a transparent hit area from the pointer to the open flyout,
// so moving diagonally toward it does not open the group the pointer crosses. Mouse only.
const finePointer =
    typeof window !== 'undefined' &&
    window.matchMedia('(hover: hover) and (pointer: fine)').matches;
const safe = ref<Record<string, string> | null>(null);

const aim = (event: PointerEvent, title?: string) => {
    const menu = document.querySelector<HTMLElement>(
        '[data-slot="dropdown-menu-content"][data-state="open"]',
    );

    if (!finePointer || openGroup.value !== title || !menu) {
        return;
    }

    const rect = menu.getBoundingClientRect();
    // Start just left of the pointer so it is inside the triangle from the first pixel.
    const left = event.clientX - 2;
    const top = Math.min(event.clientY, rect.top);
    const bottom = Math.max(event.clientY, rect.bottom);

    safe.value = {
        left: `${left}px`,
        top: `${top}px`,
        width: `${Math.max(rect.left - left, 0)}px`,
        height: `${bottom - top}px`,
        clipPath: `polygon(0 ${event.clientY - top}px, 100% ${rect.top - top}px, 100% ${rect.bottom - top}px)`,
    };
};

watch(openGroup, (title) => {
    if (title === null) {
        safe.value = null;
    }
});

const groupBadge = (group: NavGroup) =>
    group.items.reduce((sum, item) => sum + (item.badge ?? 0), 0);
</script>

<template>
    <SidebarGroup
        v-for="(group, index) in groups"
        :key="group.title ?? index"
        class="px-2 py-0"
    >
        <template v-if="state === 'expanded' || isMobile || !group.title">
            <SidebarGroupLabel v-if="group.title">{{
                $t(group.title)
            }}</SidebarGroupLabel>
            <SidebarMenu>
                <SidebarMenuItem v-for="item in group.items" :key="item.title">
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(item.href)"
                        :tooltip="$t(item.title)"
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" />
                            <span>{{ $t(item.title) }}</span>
                        </Link>
                    </SidebarMenuButton>
                    <SidebarMenuBadge v-if="item.badge">
                        {{ item.badge
                        }}<span v-if="item.badgeLabel" class="sr-only"
                            >&nbsp;{{ $t(item.badgeLabel) }}</span
                        >
                    </SidebarMenuBadge>
                </SidebarMenuItem>
            </SidebarMenu>
        </template>

        <SidebarMenu v-else>
            <SidebarMenuItem>
                <DropdownMenu
                    :open="openGroup === group.title"
                    :modal="false"
                    @update:open="
                        (open: boolean) =>
                            (openGroup = open ? group.title! : null)
                    "
                >
                    <DropdownMenuTrigger as-child>
                        <SidebarMenuButton
                            :aria-label="$t(group.title)"
                            :is-active="
                                group.items.some((item) =>
                                    isCurrentUrl(item.href),
                                )
                            "
                            @pointerenter="hoverOpen(group.title)"
                            @pointermove="aim($event, group.title)"
                            @pointerleave="hoverClose"
                        >
                            <component :is="group.icon" />
                            <template v-if="groupBadge(group)">
                                <span
                                    class="absolute top-0.5 right-0.5 size-2 rounded-full bg-primary"
                                    aria-hidden="true"
                                />
                                <span class="sr-only"
                                    >{{ groupBadge(group) }}
                                    {{ $t('inventory.low') }}</span
                                >
                            </template>
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        side="right"
                        align="start"
                        :side-offset="8"
                        class="min-w-48"
                        @pointerenter="
                            hoverOpen(group.title);
                            safe = null;
                        "
                        @pointerleave="hoverClose"
                    >
                        <DropdownMenuLabel
                            class="text-xs font-medium text-muted-foreground"
                        >
                            {{ $t(group.title) }}
                        </DropdownMenuLabel>
                        <DropdownMenuItem
                            v-for="item in group.items"
                            :key="item.title"
                            as-child
                            :class="
                                isCurrentUrl(item.href) &&
                                'bg-accent font-medium'
                            "
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span class="flex-1">{{ $t(item.title) }}</span>
                                <span
                                    v-if="item.badge"
                                    class="text-xs tabular-nums"
                                >
                                    {{ item.badge
                                    }}<span
                                        v-if="item.badgeLabel"
                                        class="sr-only"
                                        >&nbsp;{{ $t(item.badgeLabel) }}</span
                                    >
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

    <Teleport to="body">
        <div
            v-if="safe"
            class="fixed z-50"
            :style="safe"
            aria-hidden="true"
            @pointerenter="hoverOpen(openGroup ?? undefined)"
            @pointerleave="hoverClose"
        />
    </Teleport>
</template>
