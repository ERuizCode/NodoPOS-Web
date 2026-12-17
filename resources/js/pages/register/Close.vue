<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OpenSessionsTable from '@/components/OpenSessionsTable.vue';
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
import { formatCents } from '@/lib/money';
import type {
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
    openSessions: OpenSession[];
}>();

const page = usePage();

const format = (cents: number) => formatCents(cents, page.props.locale);

const counted = ref('');

const countedCents = computed(() =>
    counted.value === '' ? null : Math.round(Number(counted.value) * 100),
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
                        new Date(opening.opened_at).toLocaleString(
                            page.props.locale,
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

        <Form
            v-bind="RegisterSessionController.close.form(opening.id)"
            id="close-register-form"
            class="max-w-xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="counted_cash">{{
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
    </div>
</template>
