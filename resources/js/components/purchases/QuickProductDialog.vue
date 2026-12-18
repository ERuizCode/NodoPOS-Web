<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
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
import type { PurchaseProduct } from '@/types';

const props = defineProps<{
    // What the user had typed in the search: a barcode if it is all digits, else the name.
    initial: string;
    categories: { id: string; name: string }[];
    units: string[];
}>();

const emit = defineEmits<{ created: [product: PurchaseProduct] }>();

const open = defineModel<boolean>('open', { required: true });

// Reka's Select does not accept empty values, so "none" stands for no category.
const NONE = 'none';

const name = ref('');
const barcode = ref('');
const categoryId = ref(NONE);
const unit = ref('piece');
const price = ref('');
const taxRate = ref('16');
const image = ref<File | null>(null);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

// Every time the dialog opens it starts from what was searched.
watch(open, (value) => {
    if (!value) {
        return;
    }

    const typed = props.initial.trim();
    const isCode = /^\d{4,}$/.test(typed);

    name.value = isCode ? '' : typed;
    barcode.value = isCode ? typed : '';
    categoryId.value = NONE;
    unit.value = 'piece';
    price.value = '';
    taxRate.value = '16';
    image.value = null;
    errors.value = {};
});

const categoryLabel = () =>
    props.categories.find((category) => category.id === categoryId.value)
        ?.name ?? '';

const onImage = (event: Event) => {
    image.value = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const submit = () => {
    router.post(
        PurchaseController.storeProduct.url(),
        {
            name: name.value,
            barcode: barcode.value,
            category_id: categoryId.value === NONE ? '' : categoryId.value,
            unit: unit.value,
            price: price.value,
            tax_rate: taxRate.value,
            active: '1',
            image: image.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onFlash: (flash) => {
                const product = flash.purchase_product as
                    | PurchaseProduct
                    | undefined;

                if (product) {
                    emit('created', product);
                    open.value = false;
                }
            },
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{{ $t('purchases.new_product') }}</DialogTitle>
                <DialogDescription>
                    {{ $t('purchases.new_product_help') }}
                </DialogDescription>
            </DialogHeader>
            <form class="grid gap-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="quick-name">{{ $t('products.name') }}</Label>
                    <Input
                        id="quick-name"
                        v-model="name"
                        maxlength="255"
                        autocomplete="off"
                        required
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="quick-barcode">{{
                            $t('products.barcode')
                        }}</Label>
                        <Input
                            id="quick-barcode"
                            v-model="barcode"
                            maxlength="50"
                            inputmode="numeric"
                            autocomplete="off"
                        />
                        <InputError :message="errors.barcode" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="quick-category">{{
                            $t('products.category')
                        }}</Label>
                        <Select v-model="categoryId">
                            <SelectTrigger id="quick-category" class="w-full">
                                <SelectValue>{{
                                    categoryId === NONE
                                        ? $t('products.no_category')
                                        : categoryLabel()
                                }}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NONE">{{
                                    $t('products.no_category')
                                }}</SelectItem>
                                <SelectItem
                                    v-for="category in categories"
                                    :key="category.id"
                                    :value="category.id"
                                >
                                    {{ category.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.category_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="quick-unit">{{
                            $t('products.unit')
                        }}</Label>
                        <Select v-model="unit">
                            <SelectTrigger id="quick-unit" class="w-full">
                                <SelectValue>{{
                                    $t(`units.${unit}`)
                                }}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in units"
                                    :key="option"
                                    :value="option"
                                >
                                    {{ $t(`units.${option}`) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.unit" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="quick-price">{{
                            $t('purchases.sale_price')
                        }}</Label>
                        <Input
                            id="quick-price"
                            v-model="price"
                            type="number"
                            inputmode="decimal"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            required
                        />
                        <InputError :message="errors.price" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="quick-tax">{{
                            $t('products.tax_rate')
                        }}</Label>
                        <Input
                            id="quick-tax"
                            v-model="taxRate"
                            type="number"
                            inputmode="decimal"
                            min="0"
                            max="100"
                            step="0.01"
                            required
                        />
                        <InputError :message="errors.tax_rate" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="quick-image">{{
                            $t('products.image')
                        }}</Label>
                        <Input
                            id="quick-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="onImage"
                        />
                        <InputError :message="errors.image" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ $t('purchases.save_product') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
