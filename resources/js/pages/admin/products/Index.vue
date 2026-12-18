<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ImageOff } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/Admin/ProductController';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCents } from '@/lib/money';
import type { Paginated, ProductListItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'products.title',
                href: ProductController.index(),
            },
        ],
    },
});

const props = defineProps<{
    products: Paginated<ProductListItem>;
    filters: { search: string };
}>();

const page = usePage();

const search = ref(props.filters.search);

const formatPrice = (cents: number) => formatCents(cents, page.props.locale);

const visit = useDebounceFn(() => {
    router.get(
        ProductController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());

const importOpen = ref(false);
const importFile = ref<File | null>(null);
const importErrors = ref<Record<string, string>>({});
const importing = ref(false);

// Errors come as file, file.0, file.1... (Inertia keeps one message per key).
const importMessages = computed(() => Object.values(importErrors.value));

const submitImport = () => {
    router.post(
        ProductController.import.url(),
        { file: importFile.value },
        {
            forceFormData: true,
            onStart: () => {
                importing.value = true;
                importErrors.value = {};
            },
            onError: (errors) => {
                importErrors.value = errors;
            },
            onSuccess: () => {
                importOpen.value = false;
                importFile.value = null;
            },
            onFinish: () => {
                importing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head :title="$t('products.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('products.title')" />
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <a :href="ProductController.export.url()">
                        {{ $t('products.export') }}
                    </a>
                </Button>
                <Dialog v-model:open="importOpen">
                    <DialogTrigger as-child>
                        <Button variant="outline">
                            {{ $t('products.import') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <form class="grid gap-4" @submit.prevent="submitImport">
                            <DialogHeader>
                                <DialogTitle>{{
                                    $t('products.import_title')
                                }}</DialogTitle>
                                <DialogDescription>
                                    {{ $t('products.import_help') }}
                                </DialogDescription>
                            </DialogHeader>
                            <Input
                                type="file"
                                accept=".xlsx,.csv"
                                required
                                :aria-label="$t('products.import_file')"
                                @change="
                                    importFile =
                                        ($event.target as HTMLInputElement)
                                            .files?.[0] ?? null
                                "
                            />
                            <ul
                                v-if="importMessages.length"
                                class="max-h-40 list-disc overflow-y-auto pl-5 text-sm text-destructive"
                            >
                                <li
                                    v-for="message in importMessages"
                                    :key="message"
                                >
                                    {{ message }}
                                </li>
                            </ul>
                            <DialogFooter class="gap-2">
                                <DialogClose as-child>
                                    <Button type="button" variant="secondary">
                                        {{ $t('common.cancel') }}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    :disabled="importing || !importFile"
                                >
                                    {{ $t('products.import_submit') }}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
                <Button as-child>
                    <Link :href="ProductController.create()">
                        {{ $t('products.new') }}
                    </Link>
                </Button>
            </div>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('products.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-14">
                            <span class="sr-only">{{
                                $t('products.image')
                            }}</span>
                        </TableHead>
                        <TableHead>{{ $t('products.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('products.barcode') + ' / ' + $t('products.sku')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('products.category')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('products.price')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('products.status')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="product in products.data"
                        :key="product.id"
                    >
                        <TableCell>
                            <img
                                v-if="product.image_url"
                                :src="product.image_url"
                                :alt="product.name"
                                loading="lazy"
                                class="size-10 rounded object-cover"
                            />
                            <div
                                v-else
                                class="flex size-10 items-center justify-center rounded bg-muted text-muted-foreground"
                                aria-hidden="true"
                            >
                                <ImageOff class="size-5" />
                            </div>
                        </TableCell>
                        <TableCell class="font-medium max-md:whitespace-normal">
                            {{ product.name }}
                            <div
                                v-if="product.parent"
                                class="text-xs font-normal text-muted-foreground"
                            >
                                {{ $t('products.variant_of') }}:
                                {{ product.parent }}
                            </div>
                            <div class="text-sm font-normal md:hidden">
                                {{ formatPrice(product.price_cents) }}
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">
                            <div class="text-xs">
                                {{ product.barcode }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ product.sku }}
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">{{
                            product.category
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            formatPrice(product.price_cents)
                        }}</TableCell>
                        <TableCell class="max-md:hidden">
                            <Badge
                                :variant="
                                    product.active ? 'default' : 'secondary'
                                "
                            >
                                {{
                                    $t(
                                        product.active
                                            ? 'products.active'
                                            : 'products.inactive',
                                    )
                                }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Button variant="outline" size="sm" as-child>
                                    <Link
                                        :href="
                                            ProductController.edit(product.id)
                                        "
                                    >
                                        {{ $t('Edit') }}
                                    </Link>
                                </Button>
                                <Dialog>
                                    <DialogTrigger as-child>
                                        <Button variant="destructive" size="sm">
                                            {{ $t('Delete') }}
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>{{
                                                $t('products.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t(
                                                        'products.delete_confirm',
                                                        { name: product.name },
                                                    )
                                                }}
                                            </DialogDescription>
                                        </DialogHeader>
                                        <DialogFooter class="gap-2">
                                            <DialogClose as-child>
                                                <Button variant="secondary">
                                                    {{ $t('common.cancel') }}
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                variant="destructive"
                                                @click="
                                                    router.delete(
                                                        ProductController.destroy.url(
                                                            product.id,
                                                        ),
                                                    )
                                                "
                                            >
                                                {{ $t('Delete') }}
                                            </Button>
                                        </DialogFooter>
                                    </DialogContent>
                                </Dialog>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="products.data.length === 0" :colspan="7">
                        {{ $t('products.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="products.links" />
    </div>
</template>
