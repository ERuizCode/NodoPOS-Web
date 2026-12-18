<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AArrowDown,
    AArrowUp,
    ALargeSmall,
    Circle,
    PanelLeft,
    PanelLeftClose,
    RotateCcw,
    Rows2,
    Rows3,
    Rows4,
    Square,
    SquareRoundCorner,
    Type,
    Users,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { contrastRatio } from '@/lib/appearance';
import { confirmDelete } from '@/lib/confirm';
import { edit } from '@/routes/appearance';
import type { AppearancePrefs } from '@/types';

defineProps<{
    canSetDefault: boolean;
    businessDefault: AppearancePrefs;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'settings.nav.appearance', href: edit() }],
    },
});

const page = usePage();
const current = computed(() => page.props.appearance);

const presets = [
    'neutral',
    'blue',
    'green',
    'violet',
    'pink',
    'orange',
    'red',
    'brown',
] as const;

const isCustom = computed(() => current.value.accent.startsWith('#'));
const customColor = computed(() =>
    isCustom.value ? current.value.accent : '#2563eb',
);
const lowContrast = computed(
    () =>
        isCustom.value &&
        (contrastRatio(customColor.value, '#ffffff') < 3 ||
            contrastRatio(customColor.value, '#0a0a0a') < 3),
);

const groups = [
    {
        key: 'radius',
        options: [
            { value: 'sharp', Icon: Square },
            { value: 'soft', Icon: SquareRoundCorner },
            { value: 'round', Icon: Circle },
        ],
    },
    {
        key: 'text_size',
        options: [
            { value: 'small', Icon: AArrowDown },
            { value: 'normal', Icon: Type },
            { value: 'large', Icon: ALargeSmall },
            { value: 'xlarge', Icon: AArrowUp },
        ],
    },
    {
        key: 'density',
        options: [
            { value: 'compact', Icon: Rows4 },
            { value: 'normal', Icon: Rows3 },
            { value: 'comfortable', Icon: Rows2 },
        ],
    },
    {
        key: 'sidebar',
        options: [
            { value: 'expanded', Icon: PanelLeft },
            { value: 'icons', Icon: PanelLeftClose },
        ],
    },
] as const;

function save(key: keyof AppearancePrefs, value: string) {
    router.patch(
        AppearanceController.update(),
        { [key]: value },
        { preserveScroll: true },
    );
}

function reset() {
    router.delete(AppearanceController.destroy(), { preserveScroll: true });
}

async function useAsDefault() {
    if (
        await confirmDelete(
            trans('appearance.set_default_title'),
            trans('appearance.set_default_text'),
            trans('appearance.set_default_confirm'),
        )
    ) {
        router.put(
            AppearanceController.storeDefault(),
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="$t('settings.nav.appearance')" />

    <h1 class="sr-only">{{ $t('settings.nav.appearance') }}</h1>

    <div class="space-y-8">
        <Heading
            variant="small"
            :title="$t('settings.appearance.title')"
            :description="$t('appearance.description')"
        />

        <div class="space-y-3">
            <Heading variant="small" :title="$t('appearance.theme')" />
            <AppearanceTabs />
        </div>

        <div class="space-y-3">
            <Heading variant="small" :title="$t('appearance.accent')" />
            <div class="flex flex-wrap items-center gap-3">
                <button
                    v-for="key in presets"
                    :key="key"
                    type="button"
                    :data-accent="key"
                    :aria-label="$t(`appearance.accents.${key}`)"
                    :title="$t(`appearance.accents.${key}`)"
                    :aria-pressed="current.accent === key"
                    :class="[
                        'size-8 rounded-full bg-primary ring-offset-2 ring-offset-background transition',
                        current.accent === key
                            ? 'ring-2 ring-foreground'
                            : 'hover:ring-2 hover:ring-muted-foreground/40',
                    ]"
                    @click="save('accent', key)"
                />
                <label
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-md border px-2 py-1 text-sm',
                        isCustom ? 'ring-2 ring-foreground' : '',
                    ]"
                >
                    <input
                        type="color"
                        class="size-6 cursor-pointer border-0 bg-transparent p-0"
                        :value="customColor"
                        @change="
                            save(
                                'accent',
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    {{ $t('appearance.accent_custom') }}
                </label>
            </div>
            <p v-if="lowContrast" class="text-sm text-muted-foreground">
                {{ $t('appearance.low_contrast') }}
            </p>
        </div>

        <div v-for="group in groups" :key="group.key" class="space-y-3">
            <Heading variant="small" :title="$t(`appearance.${group.key}`)" />
            <div
                class="inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
            >
                <button
                    v-for="{ value, Icon } in group.options"
                    :key="value"
                    type="button"
                    :aria-pressed="current[group.key] === value"
                    :class="[
                        'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                        current[group.key] === value
                            ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                            : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                    ]"
                    @click="save(group.key, value)"
                >
                    <component :is="Icon" class="-ml-1 h-4 w-4" />
                    <span class="ml-1.5 text-sm">{{
                        $t(`appearance.${group.key}_options.${value}`)
                    }}</span>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <Button variant="outline" @click="reset">
                <RotateCcw class="size-4" />
                {{ $t('appearance.reset') }}
            </Button>
            <Button v-if="canSetDefault" @click="useAsDefault">
                <Users class="size-4" />
                {{ $t('appearance.set_default') }}
            </Button>
        </div>
    </div>
</template>
