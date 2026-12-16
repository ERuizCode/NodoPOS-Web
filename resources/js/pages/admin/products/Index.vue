<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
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
</script>

<template>
    <Head :title="$t('products.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('products.title')" />
            <Button as-child>
                <Link :href="ProductController.create()">
                    {{ $t('products.new') }}
                </Link>
            </Button>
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
                        <TableHead>{{ $t('products.name') }}</TableHead>
                        <TableHead>{{
                            $t('products.barcode') + ' / ' + $t('products.sku')
                        }}</TableHead>
                        <TableHead>{{ $t('products.category') }}</TableHead>
                        <TableHead>{{ $t('products.price') }}</TableHead>
                        <TableHead>{{ $t('products.status') }}</TableHead>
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
                        <TableCell class="font-medium">{{
                            product.name
                        }}</TableCell>
                        <TableCell>
                            <div class="text-xs">
                                {{ product.barcode }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ product.sku }}
                            </div>
                        </TableCell>
                        <TableCell>{{ product.category }}</TableCell>
                        <TableCell>{{
                            formatPrice(product.price_cents)
                        }}</TableCell>
                        <TableCell>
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
                            <div class="flex justify-end gap-2">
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
                    <TableEmpty v-if="products.data.length === 0" :colspan="6">
                        {{ $t('products.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="products.links" />
    </div>
</template>
