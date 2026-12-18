<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Circle,
    PanelLeft,
    PanelLeftClose,
    RotateCcw,
    Save,
    Rows2,
    Rows3,
    Rows4,
    Square,
    SquareRoundCorner,
} from '@lucide/vue';
import { computed } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import OptionGroup from '@/components/OptionGroup.vue';
import { Button } from '@/components/ui/button';
import { contrastRatio } from '@/lib/appearance';
import { edit } from '@/routes/appearance';
import { saveAppearance } from '@/lib/appearance';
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

// Main color, and a second one for the tabs inside pages; until chosen, the tabs row shows the main color selected.
const pickers = computed(() =>
    (['accent', 'tabs_accent'] as const).map((key) => {
        const raw = current.value[key];
        const value = raw === 'same' ? current.value.accent : raw;
        const custom = value.startsWith('#');

        return {
            key,
            value,
            custom,
            customColor: custom ? value : '#2563eb',
            lowContrast:
                custom &&
                (contrastRatio(value, '#ffffff') < 3 ||
                    contrastRatio(value, '#0a0a0a') < 3),
        };
    }),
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
    saveAppearance({ [key]: value });
}

function reset() {
    router.delete(AppearanceController.destroy(), { preserveScroll: true });
}

function useAsDefault() {
    router.put(
        AppearanceController.storeDefault(),
        {},
        { preserveScroll: true },
    );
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

        <div v-for="picker in pickers" :key="picker.key" class="space-y-3">
            <Heading
                variant="small"
                :title="$t(`appearance.${picker.key}`)"
                :description="
                    picker.key === 'tabs_accent'
                        ? $t('appearance.tabs_accent_help')
                        : undefined
                "
            />
            <div class="flex flex-wrap items-center gap-3">
                <button
                    v-for="key in presets"
                    :key="key"
                    type="button"
                    :data-accent="key"
                    :aria-label="$t(`appearance.accents.${key}`)"
                    :title="$t(`appearance.accents.${key}`)"
                    :aria-pressed="picker.value === key"
                    :class="[
                        'size-8 rounded-full border bg-primary ring-offset-2 ring-offset-background transition',
                        picker.value === key
                            ? 'ring-2 ring-foreground'
                            : 'hover:ring-2 hover:ring-muted-foreground/40',
                    ]"
                    @click="save(picker.key, key)"
                />
                <label
                    :class="[
                        'flex cursor-pointer items-center gap-2 rounded-md border px-2 py-1 text-sm',
                        picker.custom ? 'ring-2 ring-foreground' : '',
                    ]"
                >
                    <input
                        type="color"
                        class="size-6 cursor-pointer border-0 bg-transparent p-0"
                        :value="picker.customColor"
                        @change="
                            save(
                                picker.key,
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    {{ $t('appearance.accent_custom') }}
                </label>
            </div>
            <p v-if="picker.lowContrast" class="text-sm text-muted-foreground">
                {{ $t('appearance.low_contrast') }}
            </p>
        </div>

        <OptionGroup
            v-for="group in groups"
            :key="group.key"
            :title="$t(`appearance.${group.key}`)"
            :value="current[group.key]"
            :options="
                group.options.map((option) => ({
                    ...option,
                    label: $t(
                        `appearance.${group.key}_options.${option.value}`,
                    ),
                }))
            "
            @select="save(group.key, $event)"
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button variant="outline" @click="reset">
                <RotateCcw class="size-4" />
                {{ $t('appearance.reset') }}
            </Button>
            <template v-if="canSetDefault">
                <Button @click="useAsDefault">
                    <Save class="size-4" />
                    {{ $t('appearance.apply_to_all') }}
                </Button>
                <p class="max-w-xs text-sm text-muted-foreground">
                    {{ $t('appearance.set_default_note') }}
                </p>
            </template>
        </div>
    </div>
</template>
