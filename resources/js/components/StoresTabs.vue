<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DeviceController from '@/actions/App/Http/Controllers/Admin/DeviceController';
import RegisterController from '@/actions/App/Http/Controllers/Admin/RegisterController';
import StoreController from '@/actions/App/Http/Controllers/Admin/StoreController';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useTabAccent } from '@/composables/useTabAccent';
import { toUrl } from '@/lib/utils';

// Stores, their registers and the registers' devices are one section with a tab each.
const page = usePage();
const { isCurrentUrl } = useCurrentUrl();
const tabAccent = useTabAccent();

const tabs = computed(() =>
    [
        {
            title: 'nav.stores',
            href: StoreController.index(),
            permission: 'manage stores',
        },
        {
            title: 'registers.title',
            href: RegisterController.index(),
            permission: 'manage registers',
        },
        {
            title: 'devices.title',
            href: DeviceController.index(),
            permission: 'pair devices',
        },
    ].filter((tab) => page.props.auth.can.includes(tab.permission)),
);
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        v-bind="tabAccent"
        class="flex flex-wrap gap-1 border-b pb-2"
        :aria-label="$t('nav.stores')"
    >
        <Button
            v-for="tab in tabs"
            :key="toUrl(tab.href)"
            variant="ghost"
            size="sm"
            :class="{
                'bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground':
                    isCurrentUrl(tab.href),
            }"
            as-child
        >
            <Link
                :href="tab.href"
                :aria-current="isCurrentUrl(tab.href) ? 'page' : undefined"
            >
                {{ $t(tab.title) }}
            </Link>
        </Button>
    </nav>
</template>
