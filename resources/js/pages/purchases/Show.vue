<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useFormatDate } from '@/composables/useFormatDate';
import { useFormatCents } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import { statusIcon } from '@/lib/status';
import type { PurchaseDetail } from '@/types';

const props = defineProps<{
    purchase: PurchaseDetail;
    canCancel: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'purchases.title', href: PurchaseController.index() },
        ],
    },
});

const format = useFormatCents();
const formatDate = useFormatDate();

const reason = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const dialogOpen = ref(false);

const cancelPurchase = () => {
    router.post(
        PurchaseController.cancel.url(props.purchase.id),
        { reason: reason.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => {
                dialogOpen.value = false;
                reason.value = '';
                errors.value = {};
            },
        },
    );
};
</script>

<template>
    <Head
        :title="`${$t('purchases.title')} ${formatDate(purchase.purchased_at)}`"
    />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <Heading :title="$t('purchases.detail')" />
                <Badge
                    :variant="
                        purchase.status === 'cancelled'
                            ? 'destructive'
                            : 'secondary'
                    "
                >
                    <component
                        :is="statusIcon(purchase.status)"
                        v-if="statusIcon(purchase.status)"
                        aria-hidden="true"
                    />
                    {{ $t(`purchases.statuses.${purchase.status}`) }}
                </Badge>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="PurchaseController.index()">{{
                        $t('purchases.back')
                    }}</Link>
                </Button>
                <Dialog v-if="canCancel" v-model:open="dialogOpen">
                    <DialogTrigger as-child>
                        <Button variant="destructive">
                            {{ $t('purchases.cancel_purchase') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{{
                                $t('purchases.cancel_purchase')
                            }}</DialogTitle>
                            <DialogDescription>
                                {{ $t('purchases.confirm_cancel') }}
                            </DialogDescription>
                        </DialogHeader>
                        <RequiredNote />
                        <div class="grid gap-2">
                            <Label for="reason" required>{{
                                $t('purchases.cancel_reason')
                            }}</Label>
                            <Textarea
                                id="reason"
                                v-model="reason"
                                maxlength="500"
                                required
                            />
                            <InputError :message="errors.reason" />
                        </div>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="secondary">
                                    {{ $t('common.cancel') }}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant="destructive"
                                :disabled="processing"
                                @click="cancelPurchase"
                            >
                                {{ $t('purchases.confirm_cancel_button') }}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </div>

        <Card>
            <CardContent class="pt-6">
                <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.date') }}
                        </dt>
                        <dd class="font-medium">
                            {{ formatDate(purchase.purchased_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.store') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ purchase.store }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.supplier') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{
                                purchase.supplier ?? $t('purchases.no_supplier')
                            }}
                        </dd>
                    </div>
                    <div v-if="purchase.invoice">
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.invoice') }}
                        </dt>
                        <dd class="font-medium break-all">
                            {{ purchase.invoice }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.user') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ purchase.user }}
                        </dd>
                    </div>
                    <div v-if="purchase.notes" class="sm:col-span-2">
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.notes') }}
                        </dt>
                        <dd class="font-medium break-words whitespace-pre-line">
                            {{ purchase.notes }}
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card v-if="purchase.status === 'cancelled'" class="border-destructive">
            <CardContent class="pt-6">
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.cancelled_by') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ purchase.cancelled_by }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.cancelled_at') }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                purchase.cancelled_at
                                    ? formatDate(purchase.cancelled_at)
                                    : ''
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('purchases.cancel_reason') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ purchase.cancellation_reason }}
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('purchases.items') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="divide-y text-sm">
                    <li
                        v-for="item in purchase.items"
                        :key="item.id"
                        class="flex items-start justify-between gap-3 py-2"
                    >
                        <div class="min-w-0">
                            <div class="font-medium break-words">
                                {{ item.name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ formatQuantity(item.quantity) }}
                                {{ $t(`units.${item.unit}`) }}
                                × {{ format(item.unit_cost_cents) }}
                            </div>
                        </div>
                        <span class="shrink-0 font-semibold">{{
                            format(item.line_total_cents)
                        }}</span>
                    </li>
                </ul>
                <dl class="mt-3 grid gap-1 border-t pt-3 text-sm">
                    <div class="flex justify-between">
                        <dt>{{ $t('purchases.tax_included') }}</dt>
                        <dd>{{ format(purchase.tax_cents) }}</dd>
                    </div>
                    <div class="flex justify-between text-xl font-semibold">
                        <dt>{{ $t('purchases.total') }}</dt>
                        <dd>{{ format(purchase.total_cents) }}</dd>
                    </div>
                </dl>
            </CardContent>
        </Card>
    </div>
</template>
