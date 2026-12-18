<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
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
import type { Paginated, RoleListItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'roles.title',
                href: RoleController.index(),
            },
        ],
    },
});

const props = defineProps<{
    roles: Paginated<RoleListItem>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);

const visit = useDebounceFn(() => {
    router.get(
        RoleController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());
</script>

<template>
    <Head :title="$t('roles.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('roles.title')" />
            <Button as-child>
                <Link :href="RoleController.create()">
                    {{ $t('roles.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('roles.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('roles.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('roles.users')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('roles.permissions')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="role in roles.data" :key="role.id">
                        <TableCell class="font-medium">
                            <div class="flex items-center gap-2">
                                {{ role.label }}
                                <Badge v-if="role.is_base" variant="outline">
                                    {{ $t('roles.base') }}
                                </Badge>
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">{{
                            role.users_count
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            role.permissions_count
                        }}</TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Badge
                                    v-if="!role.can_edit && !role.can_delete"
                                    variant="secondary"
                                >
                                    {{ $t('roles.protected') }}
                                </Badge>
                                <Button
                                    v-if="role.can_edit"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <Link :href="RoleController.edit(role.id)">
                                        {{ $t('Edit') }}
                                    </Link>
                                </Button>
                                <Dialog v-if="role.can_delete">
                                    <DialogTrigger as-child>
                                        <Button variant="destructive" size="sm">
                                            {{ $t('Delete') }}
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>{{
                                                $t('roles.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t('roles.delete_confirm', {
                                                        name: role.label,
                                                    })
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
                                                        RoleController.destroy.url(
                                                            role.id,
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
                    <TableEmpty v-if="roles.data.length === 0" :colspan="4">
                        {{ $t('roles.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="roles.links" />
    </div>
</template>
