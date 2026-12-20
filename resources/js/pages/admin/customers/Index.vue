<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Coins, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
import { centsToInput, useFormatCents } from '@/lib/money';
import type { CustomerRow, Paginated } from '@/types';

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
    customers: Paginated<CustomerRow>;
    filters: { search: string };
    canCollect: boolean;
}>();

const format = useFormatCents();

const paying = ref<CustomerRow | null>(null);
const amount = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const openPayment = (customer: CustomerRow) => {
    paying.value = customer;
    amount.value = centsToInput(customer.credit_balance_cents);
    errors.value = {};
};

const collect = () => {
    if (!paying.value) {
        return;
    }

    router.post(
        CustomerController.collectPayment.url(paying.value.id),
        { amount: amount.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => (paying.value = null),
        },
    );
};

const search = useSearchVisit(props.filters.search, (search) =>
    CustomerController.index.url({ query: { search } }),
);
</script>

<template>
    <Head :title="$t('customers.title')" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :title="$t('customers.title')" />
            <Button as-child>
                <Link :href="CustomerController.create()">
                    <Plus aria-hidden="true" />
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
                        <TableHead class="max-md:hidden">{{
                            $t('customers.tax_id')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('customers.email')
                        }}</TableHead>
                        <TableHead class="max-md:hidden">{{
                            $t('customers.phone')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('credit.balance')
                        }}</TableHead>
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
                        <TableCell
                            class="font-medium max-md:whitespace-normal"
                            >{{ customer.name }}</TableCell
                        >
                        <TableCell class="max-md:hidden">{{
                            customer.tax_id
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            customer.email
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            customer.phone
                        }}</TableCell>
                        <TableCell class="text-right max-md:whitespace-normal">
                            <template
                                v-if="
                                    customer.credit_limit_cents > 0 ||
                                    customer.credit_balance_cents !== 0
                                "
                            >
                                <span
                                    :class="
                                        customer.credit_balance_cents > 0
                                            ? 'font-medium text-red-600 dark:text-red-400'
                                            : ''
                                    "
                                    >{{
                                        format(customer.credit_balance_cents)
                                    }}</span
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ $t('credit.limit') }}:
                                    {{ format(customer.credit_limit_cents) }}
                                </div>
                            </template>
                        </TableCell>
                        <TableCell class="text-right">
                            <div
                                class="flex justify-end gap-2 max-md:flex-col max-md:items-end"
                            >
                                <Button
                                    v-if="
                                        canCollect &&
                                        customer.credit_balance_cents > 0
                                    "
                                    variant="outline"
                                    size="sm"
                                    :aria-label="`${$t('credit.collect')}: ${customer.name}`"
                                    @click="openPayment(customer)"
                                >
                                    <Coins aria-hidden="true" />
                                    {{ $t('credit.collect') }}
                                </Button>
                                <Button variant="outline" size="sm" as-child>
                                    <Link
                                        :href="
                                            CustomerController.edit(customer.id)
                                        "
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
                                            $t('customers.delete_title'),
                                            $t('customers.delete_confirm', {
                                                name: customer.name,
                                            }),
                                            CustomerController.destroy.url(
                                                customer.id,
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
                    <TableEmpty v-if="customers.data.length === 0" :colspan="6">
                        {{ $t('customers.empty') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="customers.links" />

        <Dialog
            :open="paying !== null"
            @update:open="(value) => !value && (paying = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ $t('credit.collect') }}</DialogTitle>
                    <DialogDescription v-if="paying">
                        {{ paying.name }} · {{ $t('credit.balance') }}:
                        {{ format(paying.credit_balance_cents) }}
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="collect">
                    <RequiredNote />
                    <div class="grid gap-2">
                        <Label for="payment-amount" required>{{
                            $t('credit.amount')
                        }}</Label>
                        <Input
                            id="payment-amount"
                            v-model="amount"
                            type="number"
                            inputmode="decimal"
                            min="0.01"
                            step="0.01"
                            required
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ $t('credit.collect_help') }}
                        </p>
                        <InputError :message="errors.amount" />
                    </div>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ $t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            {{ $t('credit.collect') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
