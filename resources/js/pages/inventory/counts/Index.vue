<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import InventoryCountController from '@/actions/App/Http/Controllers/InventoryCountController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useFormatDate } from '@/composables/useFormatDate';
import { ALL, fromSelect } from '@/lib/filters';
import { statusIcon } from '@/lib/status';
import type {
    InventoryCategory,
    InventoryCountRow,
    InventoryOption,
    Paginated,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'inventory.title', href: InventoryController.index() },
            {
                title: 'inventory_counts.title',
                href: InventoryCountController.index(),
            },
        ],
    },
});

const props = defineProps<{
    counts: Paginated<InventoryCountRow>;
    filters: { store_id: string };
    stores: InventoryOption[];
    categories: InventoryCategory[];
    canStart: boolean;
}>();

const storeFilter = ref(props.filters.store_id || ALL);

watch(storeFilter, (value) =>
    router.get(
        InventoryCountController.index.url({
            query: { store_id: fromSelect(value) },
        }),
        {},
        { preserveState: true, replace: true },
    ),
);

const formatAt = useFormatDate();

const formatDate = (value: string | null) => (value ? formatAt(value) : '');

const statusVariant = (status: InventoryCountRow['status']) =>
    status === 'open'
        ? 'default'
        : status === 'applied'
          ? 'secondary'
          : 'outline';

const startOpen = ref(false);
const storeId = ref(props.stores[0]?.id ?? '');
const categoryId = ref(ALL);
const notes = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const start = () =>
    router.post(
        InventoryCountController.store.url(),
        {
            store_id: storeId.value,
            category_id: categoryId.value === ALL ? null : categoryId.value,
            notes: notes.value || null,
        },
        {
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
        },
    );
</script>

<template>
    <Head :title="$t('inventory_counts.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('inventory_counts.title')" />
            <Button
                v-if="canStart && stores.length > 0"
                @click="startOpen = true"
            >
                <Plus aria-hidden="true" />
                {{ $t('inventory_counts.new') }}
            </Button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <Select v-model="storeFilter">
                <SelectTrigger
                    class="w-full"
                    :aria-label="$t('inventory.store')"
                >
                    <SelectValue>{{
                        storeFilter === ALL
                            ? $t('reports.all_stores')
                            : stores.find((store) => store.id === storeFilter)
                                  ?.label
                    }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">{{
                        $t('reports.all_stores')
                    }}</SelectItem>
                    <SelectItem
                        v-for="store in stores"
                        :key="store.id"
                        :value="store.id"
                    >
                        {{ store.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="overflow-x-auto rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('inventory.store') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('inventory.category')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('inventory_counts.started_by')
                        }}</TableHead>
                        <TableHead class="text-right max-md:hidden">{{
                            $t('inventory_counts.products_counted')
                        }}</TableHead>
                        <TableHead>{{
                            $t('inventory_counts.status')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="count in counts.data" :key="count.id">
                        <TableCell class="font-medium">
                            {{ count.store }}
                            <div class="text-xs text-muted-foreground">
                                {{ formatDate(count.created_at) }}
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">{{
                            count.category ??
                            $t('inventory_counts.all_products')
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            count.user
                        }}</TableCell>
                        <TableCell class="text-right max-md:hidden">{{
                            count.items_count
                        }}</TableCell>
                        <TableCell>
                            <Badge :variant="statusVariant(count.status)">
                                <component
                                    :is="statusIcon(count.status)"
                                    v-if="statusIcon(count.status)"
                                    aria-hidden="true"
                                />
                                {{
                                    $t(
                                        `inventory_counts.status_${count.status}`,
                                    )
                                }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="
                                        InventoryCountController.show(count.id)
                                    "
                                    :aria-label="`${$t('inventory_counts.open')}: ${count.store}`"
                                >
                                    {{ $t('inventory_counts.open') }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="counts.data.length === 0" :colspan="6">
                        {{ $t('inventory_counts.none') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="counts.links" />

        <Dialog v-model:open="startOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ $t('inventory_counts.new') }}</DialogTitle>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="start">
                    <div class="grid gap-2">
                        <Label for="count-store">{{
                            $t('inventory.store')
                        }}</Label>
                        <Select v-model="storeId">
                            <SelectTrigger id="count-store" class="w-full">
                                <SelectValue>{{
                                    stores.find((store) => store.id === storeId)
                                        ?.label
                                }}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="store in stores"
                                    :key="store.id"
                                    :value="store.id"
                                >
                                    {{ store.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.store_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="count-category">{{
                            $t('inventory.category')
                        }}</Label>
                        <Select v-model="categoryId">
                            <SelectTrigger id="count-category" class="w-full">
                                <SelectValue>{{
                                    categoryId === ALL
                                        ? $t('inventory_counts.all_products')
                                        : categories.find(
                                              (category) =>
                                                  category.id === categoryId,
                                          )?.name
                                }}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="ALL">{{
                                    $t('inventory_counts.all_products')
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
                        <Label for="count-notes">{{
                            $t('inventory.notes')
                        }}</Label>
                        <Textarea
                            id="count-notes"
                            v-model="notes"
                            maxlength="500"
                        />
                        <InputError :message="errors.notes" />
                    </div>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ $t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            {{ $t('inventory_counts.start') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
