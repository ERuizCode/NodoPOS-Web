<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { ImageOff, Plus, X } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref, useTemplateRef } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import ProductController from '@/actions/App/Http/Controllers/Admin/ProductController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { Category, ProductForm, ProductStorePrice } from '@/types';

const props = defineProps<{
    product: ProductForm | null;
    categories: Pick<Category, 'id' | 'name'>[];
    units: string[];
    canEditStorePrices: boolean;
    stores?: ProductStorePrice[];
    parents: { id: string; name: string }[];
    variants: { id: string; name: string }[];
    components: { id: string; name: string; unit: string }[];
    /** Defaults when creating a variant from its parent. */
    template?: Pick<
        ProductForm,
        'parent_id' | 'category_id' | 'unit' | 'price' | 'tax_rate'
    > | null;
}>();

const title = computed(() =>
    props.product ? 'products.edit' : 'products.new',
);

const form = computed(() =>
    props.product
        ? ProductController.update.form(props.product.id)
        : ProductController.store.form(),
);

const source = props.product ?? props.template ?? null;
const categoryId = ref(source?.category_id || 'none');
const unit = ref(source?.unit ?? 'piece');
const parentId = ref(source?.parent_id || 'none');
const parentLabel = computed(
    () =>
        props.parents.find((parent) => parent.id === parentId.value)?.name ??
        trans('products.no_parent'),
);
const active = ref(props.product?.active ?? true);
const kitItems = ref(
    (props.product?.kit_items ?? []).map((item) => ({ ...item })),
);
const componentName = (id: string) =>
    props.components.find((component) => component.id === id)?.name ?? '';

const tiers = ref(
    (props.product?.price_tiers ?? []).map((tier) => ({ ...tier })),
);

// New category without leaving the form: the server sends us back with the list refreshed.
const newCategoryOpen = ref(false);
const newCategoryName = ref('');
const newCategoryError = ref<string>();
const savingCategory = ref(false);

const createCategory = () => {
    const name = newCategoryName.value.trim();
    savingCategory.value = true;
    router.post(
        CategoryController.store.url(),
        { name, inline: true },
        {
            errorBag: 'category',
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                const created = props.categories.find(
                    (category) => category.name === name,
                );

                if (created) {
                    categoryId.value = created.id;
                }

                newCategoryOpen.value = false;
                newCategoryName.value = '';
                newCategoryError.value = undefined;
            },
            onError: (errors) => (newCategoryError.value = errors.name),
            onFinish: () => (savingCategory.value = false),
        },
    );
};

const categoryLabel = computed(() => {
    if (categoryId.value === 'none') {
        return trans('products.no_category');
    }

    return (
        props.categories.find((category) => category.id === categoryId.value)
            ?.name ?? ''
    );
});
const unitLabel = computed(() => trans(`units.${unit.value}`));

const removeImage = ref(false);
const selectedImageUrl = ref<string | null>(null);
const imageInputRef = useTemplateRef('imageInputRef');

const imagePreviewUrl = computed(() => {
    if (selectedImageUrl.value) {
        return selectedImageUrl.value;
    }

    return removeImage.value ? null : (props.product?.image_url ?? null);
});

const onImageChange = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    if (selectedImageUrl.value) {
        URL.revokeObjectURL(selectedImageUrl.value);
    }

    selectedImageUrl.value = file ? URL.createObjectURL(file) : null;

    if (file) {
        removeImage.value = false;
    }
};

const onRemoveImageChange = (checked: boolean) => {
    removeImage.value = checked;

    if (!checked) {
        return;
    }

    if (selectedImageUrl.value) {
        URL.revokeObjectURL(selectedImageUrl.value);
        selectedImageUrl.value = null;
    }

    if (imageInputRef.value) {
        imageInputRef.value.$el.value = '';
    }
};

onBeforeUnmount(() => {
    if (selectedImageUrl.value) {
        URL.revokeObjectURL(selectedImageUrl.value);
    }
});

defineOptions({
    layout: (props: { product: ProductForm | null }) => ({
        breadcrumbs: [
            {
                title: 'products.title',
                href: ProductController.index(),
            },
            {
                title: props.product ? 'products.edit' : 'products.new',
                href: props.product
                    ? ProductController.edit.url(props.product.id)
                    : ProductController.create.url(),
            },
        ],
    }),
});
</script>

<template>
    <Head :title="$t(title)" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading :title="$t(title)" />

        <Form
            v-bind="form"
            class="max-w-2xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="image"
                    >{{ $t('products.image') }}
                    <span class="font-normal text-muted-foreground"
                        >({{ $t('common.optional') }})</span
                    ></Label
                >
                <div class="flex items-center gap-4">
                    <img
                        v-if="imagePreviewUrl"
                        :src="imagePreviewUrl"
                        :alt="product?.name ?? $t('products.image')"
                        class="size-24 shrink-0 rounded-md border object-cover"
                    />
                    <div
                        v-else
                        class="flex size-24 shrink-0 items-center justify-center rounded-md border bg-muted text-muted-foreground"
                        aria-hidden="true"
                    >
                        <ImageOff class="size-8" />
                    </div>
                    <div class="min-w-0 flex-1 space-y-2">
                        <Input
                            id="image"
                            ref="imageInputRef"
                            name="image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            aria-describedby="image-help"
                            @change="onImageChange"
                        />
                        <p
                            id="image-help"
                            class="text-sm text-muted-foreground"
                        >
                            {{ $t('products.image_help') }}
                        </p>
                        <template v-if="product?.image_url">
                            <div class="flex items-center gap-2">
                                <Checkbox
                                    id="remove_image"
                                    :model-value="removeImage"
                                    @update:model-value="
                                        (checked) =>
                                            onRemoveImageChange(
                                                checked === true,
                                            )
                                    "
                                />
                                <input
                                    type="hidden"
                                    name="remove_image"
                                    :value="removeImage ? '1' : '0'"
                                />
                                <Label for="remove_image" class="font-normal">
                                    {{ $t('products.remove_image') }}
                                </Label>
                            </div>
                            <InputError :message="errors.remove_image" />
                        </template>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="name">{{ $t('products.name') }}</Label>
                    <Input
                        id="name"
                        name="name"
                        class="mt-1 block w-full"
                        :default-value="product?.name ?? ''"
                        required
                        autocomplete="off"
                    />
                    <InputError class="mt-2" :message="errors.name" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="barcode">{{
                            $t('products.barcode')
                        }}</Label>
                        <Input
                            id="barcode"
                            name="barcode"
                            :default-value="product?.barcode ?? ''"
                            autocomplete="off"
                        />
                        <InputError class="mt-2" :message="errors.barcode" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="sku">{{ $t('products.sku') }}</Label>
                        <Input
                            id="sku"
                            name="sku"
                            :default-value="product?.sku ?? ''"
                            autocomplete="off"
                        />
                        <InputError class="mt-2" :message="errors.sku" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="category_id">{{
                            $t('products.category')
                        }}</Label>
                        <div class="flex gap-2">
                            <Select v-model="categoryId">
                                <SelectTrigger id="category_id" class="w-full">
                                    <SelectValue>{{
                                        categoryLabel
                                    }}</SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        {{ $t('products.no_category') }}
                                    </SelectItem>
                                    <SelectItem
                                        v-for="category in categories"
                                        :key="category.id"
                                        :value="category.id"
                                    >
                                        {{ category.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                :aria-label="$t('categories.new')"
                                :title="$t('categories.new')"
                                @click="newCategoryOpen = true"
                            >
                                <Plus class="size-4" />
                            </Button>
                        </div>
                        <input
                            type="hidden"
                            name="category_id"
                            :value="categoryId === 'none' ? '' : categoryId"
                        />
                        <InputError
                            class="mt-2"
                            :message="errors.category_id"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="unit">{{ $t('products.unit') }}</Label>
                        <Select v-model="unit">
                            <SelectTrigger id="unit" class="w-full">
                                <SelectValue>{{ unitLabel }}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="unitOption in units"
                                    :key="unitOption"
                                    :value="unitOption"
                                >
                                    {{ $t(`units.${unitOption}`) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <input type="hidden" name="unit" :value="unit" />
                        <InputError class="mt-2" :message="errors.unit" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="price">{{ $t('products.price') }}</Label>
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-muted-foreground"
                            >
                                $
                            </span>
                            <Input
                                id="price"
                                name="price"
                                type="text"
                                inputmode="decimal"
                                class="pl-7"
                                :default-value="source?.price ?? ''"
                                required
                                autocomplete="off"
                            />
                        </div>
                        <InputError class="mt-2" :message="errors.price" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="tax_rate">{{
                            $t('products.tax_rate')
                        }}</Label>
                        <div class="relative">
                            <Input
                                id="tax_rate"
                                name="tax_rate"
                                type="text"
                                inputmode="decimal"
                                class="pr-7"
                                :default-value="source?.tax_rate ?? '16'"
                                required
                                autocomplete="off"
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-muted-foreground"
                            >
                                %
                            </span>
                        </div>
                        <InputError class="mt-2" :message="errors.tax_rate" />
                    </div>
                </div>

                <div v-if="parents.length > 0" class="grid gap-2">
                    <Label for="parent_id">{{
                        $t('products.variant_of')
                    }}</Label>
                    <Select v-model="parentId">
                        <SelectTrigger
                            id="parent_id"
                            class="w-full"
                            aria-describedby="parent-help"
                        >
                            <SelectValue>{{ parentLabel }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">
                                {{ $t('products.no_parent') }}
                            </SelectItem>
                            <SelectItem
                                v-for="parent in parents"
                                :key="parent.id"
                                :value="parent.id"
                            >
                                {{ parent.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <input
                        type="hidden"
                        name="parent_id"
                        :value="parentId === 'none' ? '' : parentId"
                    />
                    <p id="parent-help" class="text-xs text-muted-foreground">
                        {{ $t('products.variant_help') }}
                    </p>
                    <InputError class="mt-2" :message="errors.parent_id" />
                </div>

                <div v-if="product && !product.parent_id" class="grid gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium">{{
                            $t('products.variants')
                        }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <Link
                                :href="
                                    ProductController.create.url({
                                        query: { parent: product.id },
                                    })
                                "
                            >
                                {{ $t('products.add_variant') }}
                            </Link>
                        </Button>
                    </div>
                    <ul v-if="variants.length > 0" class="grid gap-1 text-sm">
                        <li v-for="variant in variants" :key="variant.id">
                            <Link
                                :href="ProductController.edit.url(variant.id)"
                                class="underline-offset-4 hover:underline"
                            >
                                {{ variant.name }}
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-xs text-muted-foreground">
                        {{ $t('products.no_variants') }}
                    </p>
                </div>
                <div v-if="variants.length === 0" class="grid gap-2">
                    <input type="hidden" name="kit_items_sent" value="1" />
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span class="text-sm font-medium">{{
                            $t('products.kit_components')
                        }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="
                                kitItems.push({
                                    component_id: '',
                                    quantity: '1',
                                })
                            "
                        >
                            {{ $t('products.add_component') }}
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ $t('products.kit_help') }}
                    </p>
                    <div
                        v-for="(item, index) in kitItems"
                        :key="index"
                        class="grid grid-cols-[2fr_1fr_auto] items-start gap-2"
                    >
                        <div class="grid gap-1">
                            <Label :for="`kit-component-${index}`">{{
                                $t('products.component')
                            }}</Label>
                            <Select v-model="item.component_id">
                                <SelectTrigger
                                    :id="`kit-component-${index}`"
                                    class="w-full"
                                >
                                    <SelectValue>{{
                                        componentName(item.component_id)
                                    }}</SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="component in components"
                                        :key="component.id"
                                        :value="component.id"
                                    >
                                        {{ component.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <input
                                type="hidden"
                                :name="`kit_items[${index}][component_id]`"
                                :value="item.component_id"
                            />
                            <InputError
                                :message="
                                    errors[`kit_items.${index}.component_id`]
                                "
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`kit-quantity-${index}`">{{
                                $t('products.component_quantity')
                            }}</Label>
                            <Input
                                :id="`kit-quantity-${index}`"
                                v-model="item.quantity"
                                :name="`kit_items[${index}][quantity]`"
                                type="text"
                                inputmode="decimal"
                                required
                                autocomplete="off"
                            />
                            <InputError
                                :message="errors[`kit_items.${index}.quantity`]"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="mt-6"
                            :aria-label="$t('products.remove_component')"
                            @click="kitItems.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <InputError :message="errors.kit_items" />
                </div>
                <div class="grid gap-2">
                    <input type="hidden" name="price_tiers_sent" value="1" />
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span class="text-sm font-medium">{{
                            $t('products.price_tiers')
                        }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="tiers.push({ min_quantity: '', price: '' })"
                        >
                            {{ $t('products.add_tier') }}
                        </Button>
                    </div>
                    <p
                        id="wholesale-help"
                        class="text-xs text-muted-foreground"
                    >
                        {{ $t('products.wholesale_help') }}
                    </p>
                    <div
                        v-for="(tier, index) in tiers"
                        :key="index"
                        class="grid grid-cols-[1fr_1fr_auto] items-start gap-2"
                    >
                        <div class="grid gap-1">
                            <Label :for="`tier-quantity-${index}`">{{
                                $t('products.wholesale_min_quantity')
                            }}</Label>
                            <Input
                                :id="`tier-quantity-${index}`"
                                v-model="tier.min_quantity"
                                :name="`price_tiers[${index}][min_quantity]`"
                                type="text"
                                inputmode="decimal"
                                required
                                autocomplete="off"
                            />
                            <InputError
                                :message="
                                    errors[`price_tiers.${index}.min_quantity`]
                                "
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`tier-price-${index}`">{{
                                $t('products.wholesale_price')
                            }}</Label>
                            <Input
                                :id="`tier-price-${index}`"
                                v-model="tier.price"
                                :name="`price_tiers[${index}][price]`"
                                type="text"
                                inputmode="decimal"
                                required
                                autocomplete="off"
                            />
                            <InputError
                                :message="errors[`price_tiers.${index}.price`]"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="mt-6"
                            :aria-label="$t('products.remove_tier')"
                            @click="tiers.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <InputError :message="errors.price_tiers" />
                </div>

                <fieldset class="grid gap-4 rounded-md border p-4">
                    <legend class="px-1 text-sm font-medium">
                        {{ $t('cfdi.section') }}
                    </legend>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="sat_product_code">{{
                                $t('cfdi.sat_product_code')
                            }}</Label>
                            <Input
                                id="sat_product_code"
                                name="sat_product_code"
                                inputmode="numeric"
                                maxlength="8"
                                placeholder="50202306"
                                :default-value="product?.sat_product_code ?? ''"
                                autocomplete="off"
                            />
                            <InputError
                                class="mt-2"
                                :message="errors.sat_product_code"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="sat_unit_code">{{
                                $t('cfdi.sat_unit_code')
                            }}</Label>
                            <Input
                                id="sat_unit_code"
                                name="sat_unit_code"
                                maxlength="3"
                                placeholder="H87"
                                :default-value="product?.sat_unit_code ?? ''"
                                autocomplete="off"
                            />
                            <InputError
                                class="mt-2"
                                :message="errors.sat_unit_code"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="ieps_rate">{{
                                $t('cfdi.ieps_rate')
                            }}</Label>
                            <div class="relative">
                                <Input
                                    id="ieps_rate"
                                    name="ieps_rate"
                                    type="text"
                                    inputmode="decimal"
                                    class="pr-7"
                                    :default-value="product?.ieps_rate ?? '0'"
                                    autocomplete="off"
                                />
                                <span
                                    class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-muted-foreground"
                                >
                                    %
                                </span>
                            </div>
                            <InputError
                                class="mt-2"
                                :message="errors.ieps_rate"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ $t('cfdi.product_help') }}
                    </p>
                </fieldset>
                <div class="grid gap-2">
                    <Label for="description">{{
                        $t('products.description')
                    }}</Label>
                    <Textarea
                        id="description"
                        name="description"
                        :default-value="product?.description ?? ''"
                    />
                    <InputError class="mt-2" :message="errors.description" />
                </div>
            </div>

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Switch
                        id="active"
                        aria-describedby="active-help"
                        v-model="active"
                    />
                    <Label for="active">{{
                        $t('products.active_label')
                    }}</Label>
                    <input
                        type="hidden"
                        name="active"
                        :value="active ? '1' : '0'"
                    />
                </div>
                <p id="active-help" class="text-sm text-muted-foreground">
                    {{ $t('products.active_help') }}
                </p>
                <InputError class="mt-2" :message="errors.active" />
            </div>

            <section
                v-if="canEditStorePrices && stores?.length"
                class="space-y-4"
            >
                <div>
                    <h2 class="text-base font-medium">
                        {{ $t('products.store_prices') }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('products.store_prices_help') }}
                    </p>
                </div>

                <div
                    v-for="(store, index) in stores"
                    :key="store.id"
                    class="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_1fr_1fr] sm:items-end"
                >
                    <input
                        type="hidden"
                        :name="`store_prices[${index}][store_id]`"
                        :value="store.id"
                    />
                    <div class="font-medium">
                        {{ store.code }} {{ store.name }}
                    </div>
                    <div class="grid gap-2">
                        <Label :for="`store-price-${store.id}`">
                            {{ $t('products.price') }}
                        </Label>
                        <Input
                            :id="`store-price-${store.id}`"
                            :name="`store_prices[${index}][price]`"
                            type="text"
                            inputmode="decimal"
                            :default-value="store.price ?? ''"
                            :placeholder="$t('products.base_price')"
                            autocomplete="off"
                        />
                        <InputError
                            :message="errors[`store_prices.${index}.price`]"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label :for="`store-min-stock-${store.id}`">
                            {{ $t('products.min_stock') }}
                        </Label>
                        <Input
                            :id="`store-min-stock-${store.id}`"
                            :name="`store_prices[${index}][min_stock]`"
                            type="text"
                            inputmode="decimal"
                            :default-value="store.min_stock"
                            required
                            autocomplete="off"
                        />
                        <InputError
                            :message="errors[`store_prices.${index}.min_stock`]"
                        />
                    </div>
                    <InputError
                        class="sm:col-span-3"
                        :message="errors[`store_prices.${index}.store_id`]"
                    />
                </div>
            </section>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">{{ $t('common.save') }}</Button>
                <Button variant="secondary" as-child>
                    <Link :href="ProductController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
    <Dialog v-model:open="newCategoryOpen">
        <DialogContent>
            <!-- Its own form: Enter here must not submit the product. -->
            <form class="grid gap-4" @submit.prevent="createCategory">
                <DialogHeader>
                    <DialogTitle>{{ $t('categories.new') }}</DialogTitle>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="new_category_name">{{
                        $t('common.name')
                    }}</Label>
                    <Input
                        id="new_category_name"
                        v-model="newCategoryName"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="newCategoryError" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="savingCategory">
                        {{ $t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
