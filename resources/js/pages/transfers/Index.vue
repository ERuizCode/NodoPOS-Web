<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { useFormatDate } from '@/composables/useFormatDate';
import { ALL, fromSelect } from '@/lib/filters';
import { statusIcon } from '@/lib/status';
import type { Paginated, TransferRow, TransferStatus } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'transfers.title',
                href: StockTransferController.index(),
            },
        ],
    },
});

const props = defineProps<{
    transfers: Paginated<TransferRow>;
    filters: { status: string };
    canCreate: boolean;
}>();

const STATUSES: TransferStatus[] = ['sent', 'received', 'cancelled'];

const status = ref(props.filters.status || ALL);

watch(status, (value) =>
    router.get(
        StockTransferController.index.url({
            query: { status: fromSelect(value) },
        }),
        {},
        { preserveState: true, replace: true },
    ),
);

const formatAt = useFormatDate();

const formatDate = (value: string | null) => (value ? formatAt(value) : '');
</script>

<template>
    <Head :title="$t('transfers.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('transfers.title')" />
            <Button v-if="canCreate" as-child>
                <Link :href="StockTransferController.create()">
                    <Plus aria-hidden="true" />
                    {{ $t('transfers.new') }}
                </Link>
            </Button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <Select v-model="status">
                <SelectTrigger
                    class="w-full"
                    :aria-label="$t('transfers.status')"
                >
                    <SelectValue>{{
                        status === ALL
                            ? $t('transfers.all_statuses')
                            : $t(`transfers.status_${status}`)
                    }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">{{
                        $t('transfers.all_statuses')
                    }}</SelectItem>
                    <SelectItem
                        v-for="item in STATUSES"
                        :key="item"
                        :value="item"
                    >
                        {{ $t(`transfers.status_${item}`) }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="overflow-x-auto rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="max-md:hidden">{{
                            $t('transfers.sent_at')
                        }}</TableHead>
                        <TableHead>{{ $t('transfers.from') }}</TableHead>
                        <TableHead>{{ $t('transfers.to') }}</TableHead>
                        <TableHead class="text-right max-md:hidden">{{
                            $t('transfers.products')
                        }}</TableHead>
                        <TableHead>{{ $t('transfers.status') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="transfer in transfers.data"
                        :key="transfer.id"
                    >
                        <TableCell class="max-md:hidden">
                            {{ formatDate(transfer.sent_at) }}
                            <div class="text-xs text-muted-foreground">
                                {{ transfer.user }}
                            </div>
                        </TableCell>
                        <TableCell>{{ transfer.from }}</TableCell>
                        <TableCell>{{ transfer.to }}</TableCell>
                        <TableCell class="text-right max-md:hidden">{{
                            transfer.items_count
                        }}</TableCell>
                        <TableCell>
                            <Badge
                                :variant="
                                    transfer.status === 'sent'
                                        ? 'default'
                                        : 'secondary'
                                "
                            >
                                <component
                                    :is="statusIcon(transfer.status)"
                                    v-if="statusIcon(transfer.status)"
                                    aria-hidden="true"
                                />
                                {{ $t(`transfers.status_${transfer.status}`) }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="
                                        StockTransferController.show(
                                            transfer.id,
                                        )
                                    "
                                    :aria-label="`${$t('transfers.view')}: ${transfer.from} → ${transfer.to}`"
                                >
                                    <Eye aria-hidden="true" />
                                    {{ $t('transfers.view') }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="transfers.data.length === 0" :colspan="6">
                        {{ $t('transfers.none') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="transfers.links" />
    </div>
</template>
