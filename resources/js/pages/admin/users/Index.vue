<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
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
import type { Paginated, UserListItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'users.title',
                href: UserController.index(),
            },
        ],
    },
});

const props = defineProps<{
    users: Paginated<UserListItem>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);

const visit = useDebounceFn(() => {
    router.get(
        UserController.index.url({ query: { search: search.value } }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch(search, () => visit());
</script>

<template>
    <Head :title="$t('users.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('users.title')" />
            <Button as-child>
                <Link :href="UserController.create()">
                    {{ $t('users.new') }}
                </Link>
            </Button>
        </div>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="$t('users.search_placeholder')"
            :aria-label="$t('Search')"
        />

        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('users.name') }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('users.email')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('users.roles')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('users.stores')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('users.status')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="user in users.data" :key="user.id">
                        <TableCell class="font-medium">{{
                            user.name
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            user.email
                        }}</TableCell>
                        <TableCell class="max-md:hidden">
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="role in user.roles"
                                    :key="role"
                                    variant="outline"
                                >
                                    {{ role }}
                                </Badge>
                            </div>
                        </TableCell>
                        <TableCell class="max-md:hidden">{{
                            user.stores.join(', ')
                        }}</TableCell>
                        <TableCell class="max-md:hidden">
                            <Badge
                                :variant="user.active ? 'default' : 'secondary'"
                            >
                                {{
                                    $t(
                                        user.active
                                            ? 'users.active'
                                            : 'users.inactive',
                                    )
                                }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Button
                                    v-if="user.can_edit"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <Link :href="UserController.edit(user.id)">
                                        {{ $t('Edit') }}
                                    </Link>
                                </Button>
                                <Dialog v-if="user.can_delete">
                                    <DialogTrigger as-child>
                                        <Button variant="destructive" size="sm">
                                            {{ $t('Delete') }}
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>{{
                                                $t('users.delete_title')
                                            }}</DialogTitle>
                                            <DialogDescription>
                                                {{
                                                    $t('users.delete_confirm', {
                                                        name: user.name,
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
                                                        UserController.destroy.url(
                                                            user.id,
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
                    <TableEmpty v-if="users.data.length === 0" :colspan="6">
                        {{ $t('users.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="users.links" />
    </div>
</template>
