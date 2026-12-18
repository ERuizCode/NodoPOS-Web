<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import InputError from '@/components/InputError.vue';

type Category = { id: string; name: string };

const props = defineProps<{
    categories: Category[];
    // Only those who may manage products get "Create …".
    canCreate: boolean;
    id?: string;
}>();

// The category id, or '' for no category.
const model = defineModel<string>({ required: true });

// Reka's items do not accept empty values, so "none" stands for no category.
const NONE = 'none';

const selected = computed({
    get: () => model.value || NONE,
    set: (value: string) => (model.value = value === NONE ? '' : value),
});

const search = ref('');
const input = useTemplateRef<{ $el: HTMLInputElement }>('input');

// "Create new": empty the field and put the cursor there to type the name.
const startNew = async () => {
    search.value = '';
    await nextTick();
    input.value?.$el.focus();
};
const error = ref<string>();
const saving = ref(false);

const nameOf = (value: string) =>
    value === NONE
        ? trans('products.no_category')
        : (props.categories.find((category) => category.id === value)?.name ??
          '');

// Accents and case do not count: "lacteos" finds "Lácteos".
const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .trim();

// The input shows the chosen name; until the user types something else, list everything.
const query = computed(() =>
    search.value === nameOf(selected.value) ? '' : normalize(search.value),
);

const filtered = computed(() =>
    props.categories.filter((category) =>
        normalize(category.name).includes(query.value),
    ),
);

const offerCreate = computed(
    () =>
        props.canCreate &&
        query.value !== '' &&
        !props.categories.some(
            (category) => normalize(category.name) === query.value,
        ),
);

const create = (event: Event) => {
    // Keeps reka from selecting this row as a value.
    event.preventDefault();

    const name = search.value.trim();
    saving.value = true;
    error.value = undefined;

    router.post(
        CategoryController.store.url(),
        { name, inline: true },
        {
            errorBag: 'category',
            preserveState: true,
            preserveScroll: true,
            onFlash: (flash) => {
                const created = flash.created_category as Category | undefined;

                if (created) {
                    model.value = created.id;
                    search.value = created.name;
                }
            },
            onError: (errors) => (error.value = errors.name),
            onFinish: () => (saving.value = false),
        },
    );
};
</script>

<template>
    <div class="grid gap-2">
        <ComboboxRoot
            v-model="selected"
            ignore-filter
            open-on-click
            class="relative"
        >
            <ComboboxAnchor
                class="flex h-9 w-full items-center gap-2 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30"
            >
                <ComboboxInput
                    :id="id"
                    ref="input"
                    v-model="search"
                    :display-value="nameOf"
                    :placeholder="$t('categories.search_or_create')"
                    autocomplete="off"
                    class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground"
                    @keydown.enter.prevent
                />
                <ComboboxTrigger
                    :aria-label="$t('products.category')"
                    class="text-muted-foreground"
                >
                    <ChevronsUpDown class="size-4" />
                </ComboboxTrigger>
            </ComboboxAnchor>
            <ComboboxPortal>
                <ComboboxContent
                    position="popper"
                    :side-offset="4"
                    class="z-50 max-h-64 w-(--reka-combobox-trigger-width) min-w-48 overflow-hidden rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
                >
                    <ComboboxViewport>
                        <ComboboxItem
                            v-if="query === ''"
                            :value="NONE"
                            class="flex cursor-default items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-sm text-muted-foreground outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                        >
                            {{ $t('products.no_category') }}
                            <ComboboxItemIndicator>
                                <Check class="size-4" />
                            </ComboboxItemIndicator>
                        </ComboboxItem>
                        <ComboboxItem
                            v-for="category in filtered"
                            :key="category.id"
                            :value="category.id"
                            class="flex cursor-default items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                        >
                            <span class="truncate">{{ category.name }}</span>
                            <ComboboxItemIndicator>
                                <Check class="size-4" />
                            </ComboboxItemIndicator>
                        </ComboboxItem>
                        <ComboboxItem
                            v-if="offerCreate"
                            value="__create__"
                            :disabled="saving"
                            class="flex cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-sm font-medium outline-none data-disabled:opacity-50 data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                            @select="create"
                        >
                            <Plus class="size-4" />
                            {{
                                $t('categories.create_named', {
                                    name: search.trim(),
                                })
                            }}
                        </ComboboxItem>
                        <p
                            v-if="filtered.length === 0 && !offerCreate"
                            class="px-2 py-1.5 text-sm text-muted-foreground"
                        >
                            {{ $t('categories.no_matches') }}
                        </p>
                    </ComboboxViewport>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>
        <button
            v-if="canCreate"
            type="button"
            class="flex w-fit items-center gap-1 text-xs font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:underline focus-visible:outline-none"
            @click="startNew"
        >
            <Plus class="size-3.5" />
            {{ $t('categories.create_new') }}
        </button>
        <InputError :message="error" />
    </div>
</template>
