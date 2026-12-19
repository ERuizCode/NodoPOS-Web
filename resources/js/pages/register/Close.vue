<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OpenSessionsTable from '@/components/OpenSessionsTable.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';
import { toCents, useFormatCents } from '@/lib/money';
import type {
    CashMovement,
    OpenSession,
    RegisterOpeningDetail,
    RegisterSummary,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'register_sessions.title',
                href: RegisterSessionController.show(),
            },
        ],
    },
});

const props = defineProps<{
    opening: RegisterOpeningDetail;
    summary: RegisterSummary;
    cashMovements: CashMovement[];
    canManageCash: boolean;
    openSessions: OpenSession[];
}>();

const page = usePage();

const format = useFormatCents();

const counted = ref('');

const movementOpen = ref(false);
const movementType = ref<'in' | 'out'>('in');
const movementAmount = ref('');
const movementReason = ref('');
const movementErrors = ref<Record<string, string>>({});
const movementProcessing = ref(false);

const openMovement = (type: 'in' | 'out') => {
    movementType.value = type;
    movementAmount.value = '';
    movementReason.value = '';
    movementErrors.value = {};
    movementOpen.value = true;
};

const recordMovement = () => {
    router.post(
        RegisterSessionController.cashMovement.url(props.opening.id),
        {
            type: movementType.value,
            amount: movementAmount.value,
            reason: movementReason.value,
        },
        {
            preserveScroll: true,
            onStart: () => (movementProcessing.value = true),
            onFinish: () => (movementProcessing.value = false),
            onError: (bag) => (movementErrors.value = bag),
            onSuccess: () => (movementOpen.value = false),
        },
    );
};

const countedCents = computed(() =>
    counted.value === '' ? null : toCents(counted.value),
);

const differenceCents = computed(() =>
    countedCents.value === null
        ? null
        : countedCents.value - props.summary.expected_cash_cents,
);

const differenceText = computed(() => {
    if (differenceCents.value === null) {
        return '-';
    }

    return `${differenceCents.value > 0 ? '+' : ''}${format(differenceCents.value)}`;
});

const differenceClass = computed(() => {
    if (!differenceCents.value) {
        return '';
    }

    return differenceCents.value > 0 ? 'text-green-600' : 'text-red-600';
});

const cards = computed(() => [
    ['register_sessions.sales_count', String(props.summary.sales_count)],
    ['register_sessions.sales_total', format(props.summary.sales_total_cents)],
    ['register_sessions.cash', format(props.summary.cash_total_cents)],
    ['register_sessions.card', format(props.summary.card_total_cents)],
    ['register_sessions.transfer', format(props.summary.transfer_total_cents)],
    ['register_sessions.credit', format(props.summary.credit_total_cents)],
    ['register_sessions.cash_in', format(props.summary.cash_in_cents)],
    ['register_sessions.cash_out', format(props.summary.cash_out_cents)],
    ['register_sessions.refunds', format(props.summary.refunds_cents)],
    [
        'register_sessions.credit_payments',
        format(props.summary.credit_payments_cents),
    ],
    [
        'register_sessions.opening_float',
        format(props.summary.opening_float_cents),
    ],
    [
        'register_sessions.expected_cash',
        format(props.summary.expected_cash_cents),
    ],
]);
</script>

<template>
    <Head :title="$t('register_sessions.close')" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading :title="$t('register_sessions.close')" />

        <dl class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-muted-foreground">
                    {{ $t('register_sessions.register') }}
                </dt>
                <dd class="font-medium">{{ opening.register }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ $t('register_sessions.store') }}
                </dt>
                <dd class="font-medium">{{ opening.store }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ $t('register_sessions.user') }}
                </dt>
                <dd class="font-medium">{{ opening.user }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ $t('register_sessions.opened_at') }}
                </dt>
                <dd class="font-medium">
                    {{
                        formatDateTime(
                            opening.opened_at,
                            page.props.locale,
                            page.props.timezone,
                        )
                    }}
                </dd>
            </div>
        </dl>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card v-for="[label, value] in cards" :key="label">
                <CardHeader>
                    <CardTitle
                        class="text-sm font-medium text-muted-foreground"
                    >
                        {{ $t(label) }}
                    </CardTitle>
                </CardHeader>
                <CardContent class="text-2xl font-semibold">
                    {{ value }}
                </CardContent>
            </Card>
        </div>

        <div v-if="canManageCash" class="flex flex-wrap gap-2">
            <Button type="button" @click="openMovement('in')">
                {{ $t('cash_movements.add_in') }}
            </Button>
            <Button
                type="button"
                variant="outline"
                @click="openMovement('out')"
            >
                {{ $t('cash_movements.add_out') }}
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('cash_movements.title') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="cashMovements.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('cash_movements.empty') }}
                </p>
                <ul v-else class="divide-y text-sm">
                    <li
                        v-for="movement in cashMovements"
                        :key="movement.id"
                        class="flex flex-wrap items-start justify-between gap-2 py-2"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <Badge
                                    :variant="
                                        movement.type === 'out'
                                            ? 'destructive'
                                            : 'secondary'
                                    "
                                >
                                    {{ $t(`cash_movements.${movement.type}`) }}
                                </Badge>
                                <span class="font-medium break-words">{{
                                    movement.reason
                                }}</span>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ movement.user }} ·
                                {{
                                    formatDateTime(
                                        movement.occurred_at,
                                        page.props.locale,
                                        page.props.timezone,
                                    )
                                }}
                            </div>
                        </div>
                        <span
                            class="shrink-0 font-semibold"
                            :class="
                                movement.type === 'in'
                                    ? 'text-green-600 dark:text-green-400'
                                    : 'text-red-600 dark:text-red-400'
                            "
                        >
                            {{ movement.type === 'in' ? '+' : '-'
                            }}{{ format(movement.amount_cents) }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Form
            v-bind="RegisterSessionController.close.form(opening.id)"
            id="close-register-form"
            class="max-w-xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="counted_cash" required>{{
                    $t('register_sessions.counted_cash')
                }}</Label>
                <Input
                    id="counted_cash"
                    v-model="counted"
                    name="counted_cash"
                    type="number"
                    min="0"
                    max="9999999"
                    step="0.01"
                    inputmode="decimal"
                    class="mt-1 block w-full"
                    required
                />
                <InputError class="mt-2" :message="errors.counted_cash" />
                <p class="text-sm">
                    {{ $t('register_sessions.difference') }}:
                    <span class="font-semibold" :class="differenceClass">{{
                        differenceText
                    }}</span>
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="notes">{{ $t('register_sessions.notes') }}</Label>
                <Textarea id="notes" name="notes" />
                <InputError class="mt-2" :message="errors.notes" />
            </div>

            <Dialog>
                <DialogTrigger as-child>
                    <Button type="button" variant="destructive">
                        {{ $t('register_sessions.close') }}
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{{
                            $t('register_sessions.close')
                        }}</DialogTitle>
                        <DialogDescription>
                            {{ $t('register_sessions.confirm_close') }}
                        </DialogDescription>
                    </DialogHeader>
                    <dl class="grid gap-1 text-sm">
                        <div class="flex justify-between">
                            <dt>{{ $t('register_sessions.expected_cash') }}</dt>
                            <dd>{{ format(summary.expected_cash_cents) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>{{ $t('register_sessions.counted_cash') }}</dt>
                            <dd>
                                {{
                                    countedCents === null
                                        ? '-'
                                        : format(countedCents)
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between font-semibold">
                            <dt>{{ $t('register_sessions.difference') }}</dt>
                            <dd :class="differenceClass">
                                {{ differenceText }}
                            </dd>
                        </div>
                    </dl>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ $t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button
                            form="close-register-form"
                            variant="destructive"
                            :disabled="processing"
                        >
                            {{ $t('register_sessions.close') }}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Form>

        <OpenSessionsTable :sessions="openSessions" />

        <Dialog v-if="canManageCash" v-model:open="movementOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        $t(
                            movementType === 'in'
                                ? 'cash_movements.add_in'
                                : 'cash_movements.add_out',
                        )
                    }}</DialogTitle>
                </DialogHeader>
                <RequiredNote />
                <div class="grid gap-2">
                    <Label for="movement_amount" required>{{
                        $t('cash_movements.amount')
                    }}</Label>
                    <Input
                        id="movement_amount"
                        v-model="movementAmount"
                        type="number"
                        min="0.01"
                        max="9999999"
                        step="0.01"
                        inputmode="decimal"
                        required
                    />
                    <InputError :message="movementErrors.amount" />
                </div>
                <div class="grid gap-2">
                    <Label for="movement_reason" required>{{
                        $t('cash_movements.reason')
                    }}</Label>
                    <Textarea
                        id="movement_reason"
                        v-model="movementReason"
                        maxlength="500"
                        required
                    />
                    <InputError :message="movementErrors.reason" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="movementProcessing"
                        @click="recordMovement"
                    >
                        {{ $t('cash_movements.add') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
