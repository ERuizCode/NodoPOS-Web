<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Languages,
    LockKeyhole,
    MonitorSmartphone,
    Palette,
    PersonStanding,
    UserRound,
} from '@lucide/vue';
import { computed } from 'vue';
import DeviceController from '@/actions/App/Http/Controllers/Admin/DeviceController';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useTabAccent } from '@/composables/useTabAccent';
import { toUrl } from '@/lib/utils';
import { edit as editAccessibility } from '@/routes/accessibility';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editLanguage } from '@/routes/language';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const page = usePage();

const sidebarNavItems = computed<NavItem[]>(() => [
    {
        title: 'settings.nav.profile',
        href: editProfile(),
        icon: UserRound,
    },
    {
        title: 'settings.nav.security',
        href: editSecurity(),
        icon: LockKeyhole,
    },
    {
        title: 'settings.nav.appearance',
        href: editAppearance(),
        icon: Palette,
    },
    {
        title: 'settings.nav.accessibility',
        href: editAccessibility(),
        icon: PersonStanding,
    },
    {
        title: 'language.title',
        href: editLanguage(),
        icon: Languages,
    },
    ...(page.props.auth.can.includes('manage settings')
        ? [
              {
                  title: 'nav.business',
                  href: SettingsController.edit(),
                  icon: Building2,
              },
          ]
        : []),
    ...(page.props.auth.can.includes('pair devices')
        ? [
              {
                  title: 'devices.title',
                  href: DeviceController.index(),
                  icon: MonitorSmartphone,
              },
          ]
        : []),
]);

const { isCurrentOrParentUrl } = useCurrentUrl();
const tabAccent = useTabAccent();
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            :title="$t('settings.title')"
            :description="$t('settings.description')"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    v-bind="tabAccent"
                    class="flex flex-col space-y-1 space-x-0"
                    :aria-label="$t('settings.title')"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            {
                                'bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground':
                                    isCurrentOrParentUrl(item.href),
                            },
                        ]"
                        as-child
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" class="h-4 w-4" />
                            {{ $t(item.title) }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div class="min-w-0 flex-1 md:max-w-2xl">
                <section class="max-w-xl space-y-12">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
