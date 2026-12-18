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
    Save,
    Rows2,
    Rows3,
    Rows4,
    Square,
    SquareRoundCorner,
    Type,
} from '@lucide/vue';
import { computed } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useTabAccent } from '@/composables/useTabAccent';
import { contrastRatio } from '@/lib/appearance';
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

// Main color, and a second one for the tabs inside pages ("same" follows the main one).
const pickers = computed(() =>
    (['accent', 'tabs_accent'] as const).map((key) => {
        const value = current.value[key];
        const custom = value.startsWith('#');

        return {
            key,
            value,
            options: key === 'tabs_accent' ? ['same', ...presets] : presets,
            custom,
            customColor: custom ? value : '#2563eb',
            lowContrast:
                custom &&
                (contrastRatio(value, '#ffffff') < 3 ||
                    contrastRatio(value, '#0a0a0a') < 3),
        };
    }),
);

const tabAccent = useTabAccent();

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
                <template v-for="key in picker.options" :key="key">
                    <button
                        v-if="key === 'same'"
                        type="button"
                        :aria-pressed="picker.value === key"
                        :class="[
                            'h-8 rounded-full border px-3 text-sm ring-offset-2 ring-offset-background transition',
                            picker.value === key
                                ? 'ring-2 ring-foreground'
                                : 'hover:ring-2 hover:ring-muted-foreground/40',
                        ]"
                        @click="save(picker.key, key)"
                    >
                        {{ $t('appearance.accents.same') }}
                    </button>
                    <button
                        v-else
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
                </template>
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

        <div v-for="group in groups" :key="group.key" class="space-y-3">
            <Heading variant="small" :title="$t(`appearance.${group.key}`)" />
            <div
                v-bind="tabAccent"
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
                            ? 'bg-white text-primary shadow-xs dark:bg-neutral-700'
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

        <div class="flex flex-wrap items-center gap-3">
            <Button variant="outline" @click="reset">
                <RotateCcw class="size-4" />
                {{ $t('appearance.reset') }}
            </Button>
            <template v-if="canSetDefault">
                <Button @click="useAsDefault">
                    <Save class="size-4" />
                    {{ $t('common.save_changes') }}
                </Button>
                <p class="max-w-xs text-sm text-muted-foreground">
                    {{ $t('appearance.set_default_note') }}
                </p>
            </template>
        </div>
    </div>
</template>
