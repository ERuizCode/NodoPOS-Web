<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import RegisterController from '@/actions/App/Http/Controllers/Admin/RegisterController';
import Heading from '@/components/Heading.vue';
import StoresTabs from '@/components/StoresTabs.vue';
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
import type { Paginated, Register } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'registers.title',
                href: RegisterController.index(),
            },
        ],
    },
});

const props = defineProps<{
    registers: Paginated<Register>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);

const visit = useDebounceFn(() => {
    router.get(
        RegisterController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());
</script>

<template>
    <Head :title="$t('registers.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <StoresTabs />
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('registers.title')" />
            <Button as-child>
                <Link :href="RegisterController.create()">
                    {{ $t('registers.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('registers.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="max-md:hidden">{{
                            $t('registers.store')
                        }}</TableHead>
                        <TableHead>{{ $t('registers.code') }}</TableHead>
                        <TableHead>{{ $t('registers.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('registers.status')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="register in registers.data"
                        :key="register.id"
                    >
                        <TableCell class="max-md:hidden">{{
                            register.store
                        }}</TableCell>
                        <TableCell class="font-medium">{{
                            register.code
                        }}</TableCell>
                        <TableCell>{{ register.name }}</TableCell>
                        <TableCell class="max-md:hidden">
                            <Badge
                                :variant="
                                    register.active ? 'default' : 'secondary'
                                "
                            >
                                {{
                                    $t(
                                        register.active
                                            ? 'registers.active'
                                            : 'registers.inactive',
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
                                            RegisterController.edit(register.id)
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
                                                $t('registers.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t(
                                                        'registers.delete_confirm',
                                                        { name: register.name },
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
                                                        RegisterController.destroy.url(
                                                            register.id,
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
                    <TableEmpty v-if="registers.data.length === 0" :colspan="5">
                        {{ $t('registers.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="registers.links" />
    </div>
</template>
