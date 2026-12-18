<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useSearchVisit } from '@/composables/useSearchVisit';
import { confirmDelete } from '@/lib/confirm';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Category, Paginated } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'categories.title',
                href: CategoryController.index(),
            },
        ],
    },
});

const props = defineProps<{
    categories: Paginated<Category>;
    filters: { search: string };
}>();

const search = useSearchVisit(props.filters.search, (search) =>
    CategoryController.index.url({ query: { search } }),
);
</script>

<template>
    <Head :title="$t('categories.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('categories.title')" />
            <Button as-child>
                <Link :href="CategoryController.create()">
                    {{ $t('categories.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('categories.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('common.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('categories.description')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('categories.products')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="category in categories.data"
                        :key="category.id"
                    >
                        <TableCell class="font-medium">{{
                            category.name
                        }}</TableCell>
                        <TableCell
                            class="max-w-xs truncate text-muted-foreground max-md:hidden"
                        >
                            {{ category.description }}
                        </TableCell>
                        <TableCell class="max-md:hidden">{{
                            category.products_count
                        }}</TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Button variant="outline" size="sm" as-child>
                                    <Link
                                        :href="
                                            CategoryController.edit(category.id)
                                        "
                                    >
                                        {{ $t('Edit') }}
                                    </Link>
                                </Button>
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    @click="
                                        async () =>
                                            (await confirmDelete(
                                                $t('categories.delete_title'),
                                                $t(
                                                    'categories.delete_confirm',
                                                    { name: category.name },
                                                ),
                                            )) &&
                                            router.delete(
                                                CategoryController.destroy.url(
                                                    category.id,
                                                ),
                                            )
                                    "
                                >
                                    {{ $t('Delete') }}
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty
                        v-if="categories.data.length === 0"
                        :colspan="4"
                    >
                        {{ $t('categories.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="categories.links" />
    </div>
</template>
