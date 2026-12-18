<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AArrowDown,
    AArrowUp,
    ALargeSmall,
    BookOpenText,
    Contrast,
    Eye,
    Hand,
    LetterText,
    Monitor,
    MousePointer2,
    Pause,
    RotateCcw,
    Save,
    Square,
    SquareSquare,
    Sun,
    Type,
    WholeWord,
} from '@lucide/vue';
import { computed } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import Heading from '@/components/Heading.vue';
import OptionGroup from '@/components/OptionGroup.vue';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/accessibility';
import { saveAppearance } from '@/lib/appearance';
import type { AppearancePrefs } from '@/types';

defineProps<{
    canSetDefault: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'settings.nav.accessibility', href: edit() }],
    },
});

const page = usePage();
const current = computed(() => page.props.appearance);

const groups = [
    {
        key: 'text_size',
        help: false,
        options: [
            { value: 'small', Icon: AArrowDown },
            { value: 'normal', Icon: Type },
            { value: 'large', Icon: ALargeSmall },
            { value: 'xlarge', Icon: AArrowUp },
        ],
    },
    {
        key: 'font',
        help: true,
        options: [
            { value: 'normal', Icon: Type },
            { value: 'legible', Icon: Eye },
            { value: 'dyslexic', Icon: BookOpenText },
        ],
    },
    {
        key: 'spacing',
        help: true,
        options: [
            { value: 'normal', Icon: LetterText },
            { value: 'wide', Icon: WholeWord },
        ],
    },
    {
        key: 'contrast',
        help: true,
        options: [
            { value: 'normal', Icon: Sun },
            { value: 'high', Icon: Contrast },
        ],
    },
    {
        key: 'motion',
        help: true,
        options: [
            { value: 'system', Icon: Monitor },
            { value: 'reduce', Icon: Pause },
        ],
    },
    {
        key: 'focus',
        help: true,
        options: [
            { value: 'normal', Icon: Square },
            { value: 'strong', Icon: SquareSquare },
        ],
    },
    {
        key: 'targets',
        help: true,
        options: [
            { value: 'normal', Icon: MousePointer2 },
            { value: 'large', Icon: Hand },
        ],
    },
] as const;

function save(key: keyof AppearancePrefs, value: string) {
    saveAppearance({ [key]: value });
}

function reset() {
    router.delete(AppearanceController.destroyAccessibility(), {
        preserveScroll: true,
    });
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
    <Head :title="$t('settings.nav.accessibility')" />

    <h1 class="sr-only">{{ $t('settings.nav.accessibility') }}</h1>

    <div class="space-y-8">
        <Heading
            variant="small"
            :title="$t('accessibility.title')"
            :description="$t('accessibility.description')"
        />

        <OptionGroup
            v-for="group in groups"
            :key="group.key"
            :title="$t(`accessibility.${group.key}`)"
            :description="
                group.help ? $t(`accessibility.${group.key}_help`) : undefined
            "
            :value="current[group.key]"
            :options="
                group.options.map((option) => ({
                    ...option,
                    label: $t(
                        `accessibility.${group.key}_options.${option.value}`,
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
                    {{ $t('accessibility.set_default_note') }}
                </p>
            </template>
        </div>
    </div>
</template>
