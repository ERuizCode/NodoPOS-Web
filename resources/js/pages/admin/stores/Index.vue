<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import StoreController from '@/actions/App/Http/Controllers/Admin/StoreController';
import Heading from '@/components/Heading.vue';
import StoresTabs from '@/components/StoresTabs.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { useSearchVisit } from '@/composables/useSearchVisit';
import { confirmAndDelete } from '@/lib/confirm';
import type { Paginated, Store } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'stores.title',
                href: StoreController.index(),
            },
        ],
    },
});

const props = defineProps<{
    stores: Paginated<Store>;
    filters: { search: string };
}>();

const search = useSearchVisit(props.filters.search, (search) =>
    StoreController.index.url({ query: { search } }),
);
</script>

<template>
    <Head :title="$t('stores.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <StoresTabs />
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('stores.title')" />
            <Button as-child>
                <Link :href="StoreController.create()">
                    <Plus aria-hidden="true" />
                    {{ $t('stores.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('stores.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('stores.code') }}</TableHead>
                        <TableHead>{{ $t('stores.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('stores.phone')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('stores.registers')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('stores.status')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="store in stores.data" :key="store.id">
                        <TableCell class="font-medium">{{
                            store.code
                        }}</TableCell>
                        <TableCell>{{ store.name }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            store.phone
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            store.registers_count
                        }}</TableCell>
                        <TableCell class="max-md:hidden">
                            <Badge
                                :variant="
                                    store.active ? 'success' : 'secondary'
                                "
                            >
                                {{
                                    $t(
                                        store.active
                                            ? 'stores.active'
                                            : 'stores.inactive',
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
                                        :href="StoreController.edit(store.id)"
                                    >
                                        <Pencil aria-hidden="true" />
                                        {{ $t('Edit') }}
                                    </Link>
                                </Button>
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    @click="
                                        confirmAndDelete(
                                            $t('stores.delete_title'),
                                            $t('stores.delete_confirm', {
                                                name: store.name,
                                            }),
                                            StoreController.destroy.url(
                                                store.id,
                                            ),
                                        )
                                    "
                                >
                                    <Trash2 aria-hidden="true" />
                                    {{ $t('Delete') }}
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="stores.data.length === 0" :colspan="6">
                        {{ $t('stores.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="stores.links" />
    </div>
</template>
