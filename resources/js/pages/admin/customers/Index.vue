<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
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
import type { Customer, Paginated } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'customers.title',
                href: CustomerController.index(),
            },
        ],
    },
});

const props = defineProps<{
    customers: Paginated<Customer>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);

const visit = useDebounceFn(() => {
    router.get(
        CustomerController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());
</script>

<template>
    <Head :title="$t('customers.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('customers.title')" />
            <Button as-child>
                <Link :href="CustomerController.create()">
                    {{ $t('customers.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('customers.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('customers.name') }}</TableHead>
                        <TableHead>{{ $t('customers.tax_id') }}</TableHead>
                        <TableHead>{{ $t('customers.email') }}</TableHead>
                        <TableHead>{{ $t('customers.phone') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="customer in customers.data"
                        :key="customer.id"
                    >
                        <TableCell class="font-medium">{{
                            customer.name
                        }}</TableCell>
                        <TableCell>{{ customer.tax_id }}</TableCell>
                        <TableCell>{{ customer.email }}</TableCell>
                        <TableCell>{{ customer.phone }}</TableCell>
                        <TableCell class="text-right">
                            <div class="flex justify-end gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link
                                        :href="
                                            CustomerController.edit(customer.id)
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
                                                $t('customers.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t(
                                                        'customers.delete_confirm',
                                                        { name: customer.name },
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
                                                        CustomerController.destroy.url(
                                                            customer.id,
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
                    <TableEmpty v-if="customers.data.length === 0" :colspan="5">
                        {{ $t('customers.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="customers.links" />
    </div>
</template>
