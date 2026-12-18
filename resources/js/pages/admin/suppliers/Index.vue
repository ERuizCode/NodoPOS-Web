<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import SupplierController from '@/actions/App/Http/Controllers/Admin/SupplierController';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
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
import type { Paginated, Supplier } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'suppliers.title',
                href: SupplierController.index(),
            },
        ],
    },
});

const props = defineProps<{
    suppliers: Paginated<Supplier>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);

const visit = useDebounceFn(() => {
    router.get(
        SupplierController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());
</script>

<template>
    <Head :title="$t('suppliers.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('suppliers.title')" />
            <Button as-child>
                <Link :href="SupplierController.create()">
                    {{ $t('suppliers.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('suppliers.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('suppliers.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('suppliers.contact_name')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('suppliers.email')
                        }}</TableHead>
                        <TableHead>{{ $t('suppliers.phone') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="supplier in suppliers.data"
                        :key="supplier.id"
                    >
                        <TableCell class="font-medium">{{
                            supplier.name
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            supplier.contact_name
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            supplier.email
                        }}</TableCell>
                        <TableCell>{{ supplier.phone }}</TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Button variant="outline" size="sm" as-child>
                                    <Link
                                        :href="
                                            SupplierController.edit(supplier.id)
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
                                                $t('suppliers.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t(
                                                        'suppliers.delete_confirm',
                                                        { name: supplier.name },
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
                                                        SupplierController.destroy.url(
                                                            supplier.id,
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
                    <TableEmpty v-if="suppliers.data.length === 0" :colspan="5">
                        {{ $t('suppliers.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="suppliers.links" />
    </div>
</template>
