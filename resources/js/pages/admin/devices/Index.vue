<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onUnmounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import DeviceController from '@/actions/App/Http/Controllers/Admin/DeviceController';
import Heading from '@/components/Heading.vue';
import StoresTabs from '@/components/StoresTabs.vue';
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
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
import type {
    DeviceRow,
    PairableRegister,
    Paginated,
    PairingCodeFlash,
    PendingPairingCode,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'devices.title', href: DeviceController.index() },
        ],
    },
});

const props = defineProps<{
    devices: Paginated<DeviceRow>;
    pending: PendingPairingCode[];
    registers: PairableRegister[];
    stores: { id: string; label: string }[];
    filters: { store_id: string; status: string };
}>();

const page = usePage();

const formatDate = (value: string | null) =>
    value
        ? new Date(value).toLocaleString(page.props.locale)
        : trans('devices.never');

// Reka's Select does not accept empty values, so "all" stands for no filter.
const ALL = 'all';

const storeId = ref(props.filters.store_id || ALL);
const status = ref(props.filters.status || ALL);

const storeLabel = computed(
    () =>
        props.stores.find((store) => store.id === storeId.value)?.label ??
        trans('devices.all_stores'),
);

watch([storeId, status], () => {
    const clean = (value: string) => (value === ALL ? '' : value);

    router.get(
        DeviceController.index.url({
            query: {
                store_id: clean(storeId.value),
                status: clean(status.value),
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
});

// Generate code dialog.
const generating = ref(false);
const registerId = ref('');
const processing = ref(false);
const codeError = ref('');
const generated = ref<PairingCodeFlash | null>(null);
const codeOpen = ref(false);
const codeText = ref<HTMLElement | null>(null);

const selectedRegister = computed(() =>
    props.registers.find((register) => register.id === registerId.value),
);

const generate = () => {
    processing.value = true;
    codeError.value = '';

    router.post(
        DeviceController.storeCode.url(),
        { register_id: registerId.value },
        {
            preserveScroll: true,
            onFlash: (flash) => {
                const data = flash.pairing_code as PairingCodeFlash | undefined;

                if (data) {
                    generated.value = data;
                    generating.value = false;
                    codeOpen.value = true;
                    registerId.value = '';
                }
            },
            onError: (errors) => {
                codeError.value = errors.register_id ?? '';
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const copy = async () => {
    if (!generated.value) {
        return;
    }

    try {
        // navigator.clipboard is missing on plain-http origins.
        await navigator.clipboard.writeText(generated.value.code);
        toast.success(trans('devices.copied'));

        return;
    } catch {
        // Fall through to manual copy.
    }

    if (codeText.value) {
        window.getSelection()?.selectAllChildren(codeText.value);
    }

    toast.info(trans('devices.copy_manual'));
};

// Countdown to the code's expiry; capped at 15:00 so a slightly fast client clock never shows more.
const CODE_TTL_MS = 15 * 60 * 1000;
const remainingMs = ref(0);
let countdown: ReturnType<typeof setInterval> | undefined;

const stopCountdown = () => {
    clearInterval(countdown);
    countdown = undefined;
};

const tick = (deadline: number) => {
    remainingMs.value = Math.max(0, deadline - Date.now());

    if (remainingMs.value === 0) {
        stopCountdown();
    }
};

const remainingLabel = computed(() => {
    const seconds = Math.ceil(remainingMs.value / 1000);

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
});

watch(codeOpen, (open) => {
    stopCountdown();

    if (!open) {
        generated.value = null;

        return;
    }

    const expiresAt = generated.value
        ? Date.parse(generated.value.expires_at)
        : NaN;
    const deadline = Math.min(
        Number.isNaN(expiresAt) ? Infinity : expiresAt,
        Date.now() + CODE_TTL_MS,
    );

    tick(deadline);
    countdown = setInterval(() => tick(deadline), 1000);
});

onUnmounted(stopCountdown);

// Revoke dialog (one for the whole list).
const revoking = ref<DeviceRow | null>(null);
const revokeOpen = computed({
    get: () => revoking.value !== null,
    set: (value: boolean) => {
        if (!value) {
            revoking.value = null;
        }
    },
});

const revoke = () => {
    if (!revoking.value) {
        return;
    }

    router.post(
        DeviceController.revoke.url(revoking.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                revoking.value = null;
            },
            onError: (errors) => {
                toast.error(
                    Object.values(errors)[0] ??
                        trans('common.something_went_wrong'),
                );
                revoking.value = null;
            },
        },
    );
};
</script>

<template>
    <Head :title="$t('devices.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <StoresTabs />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('devices.title')" />
            <Button @click="generating = true">
                {{ $t('devices.generate_code') }}
            </Button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <Select v-model="storeId">
                <SelectTrigger class="w-full" :aria-label="$t('devices.store')">
                    <SelectValue>{{ storeLabel }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">{{
                        $t('devices.all_stores')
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
            <Select v-model="status">
                <SelectTrigger
                    class="w-full"
                    :aria-label="$t('devices.status')"
                >
                    <SelectValue>{{
                        status === ALL
                            ? $t('devices.all_statuses')
                            : $t(`devices.${status}`)
                    }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">{{
                        $t('devices.all_statuses')
                    }}</SelectItem>
                    <SelectItem value="active">{{
                        $t('devices.active')
                    }}</SelectItem>
                    <SelectItem value="revoked">{{
                        $t('devices.revoked')
                    }}</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <!-- Phones: cards. -->
        <div class="space-y-2 md:hidden">
            <p
                v-if="devices.data.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ $t('devices.no_devices') }}
            </p>
            <Card v-for="device in devices.data" :key="device.id">
                <CardContent class="space-y-2 p-4 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="font-medium">{{ device.name }}</p>
                            <p class="text-muted-foreground">
                                {{ device.store }} · {{ device.register }}
                            </p>
                        </div>
                        <Badge
                            :variant="device.revoked ? 'secondary' : 'default'"
                        >
                            {{
                                $t(
                                    device.revoked
                                        ? 'devices.revoked'
                                        : 'devices.active',
                                )
                            }}
                        </Badge>
                    </div>
                    <dl class="grid grid-cols-2 gap-1 text-muted-foreground">
                        <dt>{{ $t('devices.paired_at') }}</dt>
                        <dd>{{ formatDate(device.paired_at) }}</dd>
                        <dt>{{ $t('devices.last_sync') }}</dt>
                        <dd>{{ formatDate(device.last_synced_at) }}</dd>
                        <dt>{{ $t('devices.last_used') }}</dt>
                        <dd>{{ formatDate(device.last_used_at) }}</dd>
                    </dl>
                    <Button
                        v-if="!device.revoked"
                        variant="destructive"
                        size="sm"
                        @click="revoking = device"
                    >
                        {{ $t('devices.revoke') }}
                    </Button>
                </CardContent>
            </Card>
        </div>

        <!-- Tablets and larger: table. -->
        <div class="hidden rounded-md border md:block">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('common.name') }}</TableHead>
                        <TableHead>{{ $t('devices.store') }}</TableHead>
                        <TableHead>{{ $t('devices.register') }}</TableHead>
                        <TableHead>{{ $t('devices.paired_at') }}</TableHead>
                        <TableHead>{{ $t('devices.last_sync') }}</TableHead>
                        <TableHead>{{ $t('devices.last_used') }}</TableHead>
                        <TableHead>{{ $t('devices.status') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="device in devices.data" :key="device.id">
                        <TableCell class="font-medium">{{
                            device.name
                        }}</TableCell>
                        <TableCell>{{ device.store }}</TableCell>
                        <TableCell>{{ device.register }}</TableCell>
                        <TableCell>{{
                            formatDate(device.paired_at)
                        }}</TableCell>
                        <TableCell>{{
                            formatDate(device.last_synced_at)
                        }}</TableCell>
                        <TableCell>{{
                            formatDate(device.last_used_at)
                        }}</TableCell>
                        <TableCell>
                            <Badge
                                :variant="
                                    device.revoked ? 'secondary' : 'default'
                                "
                            >
                                {{
                                    $t(
                                        device.revoked
                                            ? 'devices.revoked'
                                            : 'devices.active',
                                    )
                                }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                v-if="!device.revoked"
                                variant="destructive"
                                size="sm"
                                @click="revoking = device"
                            >
                                {{ $t('devices.revoke') }}
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="devices.data.length === 0" :colspan="8">
                        {{ $t('devices.no_devices') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="devices.links" />

        <div v-if="pending.length > 0" class="space-y-2">
            <h2 class="text-lg font-medium">
                {{ $t('devices.pending_codes') }}
            </h2>
            <div class="space-y-2 md:hidden">
                <Card v-for="code in pending" :key="code.id">
                    <CardContent class="space-y-1 p-4 text-sm">
                        <p class="font-medium">{{ code.register }}</p>
                        <p class="text-muted-foreground">{{ code.store }}</p>
                        <p class="text-muted-foreground">
                            {{ $t('devices.expires_at') }}:
                            {{ formatDate(code.expires_at) }}
                        </p>
                        <p class="text-muted-foreground">
                            {{ $t('devices.created_by') }}:
                            {{ code.created_by }}
                        </p>
                    </CardContent>
                </Card>
            </div>
            <div class="hidden rounded-md border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ $t('devices.store') }}</TableHead>
                            <TableHead>{{ $t('devices.register') }}</TableHead>
                            <TableHead>{{
                                $t('devices.expires_at')
                            }}</TableHead>
                            <TableHead>{{
                                $t('devices.created_by')
                            }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="code in pending" :key="code.id">
                            <TableCell>{{ code.store }}</TableCell>
                            <TableCell>{{ code.register }}</TableCell>
                            <TableCell>{{
                                formatDate(code.expires_at)
                            }}</TableCell>
                            <TableCell>{{ code.created_by }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </div>

    <Dialog v-model:open="generating">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('devices.generate_code') }}</DialogTitle>
                <DialogDescription>{{
                    $t('devices.register')
                }}</DialogDescription>
            </DialogHeader>
            <div class="grid gap-2">
                <Label for="pairing_register">{{
                    $t('devices.register')
                }}</Label>
                <Select v-model="registerId">
                    <SelectTrigger id="pairing_register" class="w-full">
                        <SelectValue>{{
                            selectedRegister?.label ??
                            $t('register_sessions.select_register')
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="register in registers"
                            :key="register.id"
                            :value="register.id"
                        >
                            {{ register.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p
                    v-if="selectedRegister?.has_active_device"
                    class="text-sm text-amber-600"
                >
                    {{ $t('devices.replaces_device') }}
                </p>
                <InputError :message="codeError" />
            </div>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{
                        $t('common.cancel')
                    }}</Button>
                </DialogClose>
                <Button :disabled="processing || !registerId" @click="generate">
                    {{ $t('devices.generate_code') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="codeOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('devices.code_title') }}</DialogTitle>
                <DialogDescription>
                    {{
                        $t('devices.code_help', {
                            register: generated?.register ?? '',
                        })
                    }}
                </DialogDescription>
            </DialogHeader>
            <div class="flex flex-col items-center gap-3">
                <p
                    ref="codeText"
                    class="font-mono text-4xl font-bold tracking-widest select-all"
                >
                    {{ generated?.code }}
                </p>
                <Button variant="outline" @click="copy">
                    {{ $t('devices.copy') }}
                </Button>
                <p
                    v-if="remainingMs > 0"
                    class="text-center"
                    role="timer"
                    :aria-label="`${$t('devices.expires_in')} ${remainingLabel}`"
                >
                    <span class="block text-sm text-muted-foreground">
                        {{ $t('devices.expires_in') }}
                    </span>
                    <span
                        class="font-mono text-3xl font-semibold tabular-nums"
                        :class="
                            remainingMs <= 60_000
                                ? 'text-destructive'
                                : 'text-foreground'
                        "
                    >
                        {{ remainingLabel }}
                    </span>
                </p>
                <p v-else class="text-sm font-medium text-destructive">
                    {{ $t('devices.code_expired') }}
                </p>
                <p class="text-sm font-medium text-amber-600">
                    {{ $t('devices.code_once') }}
                </p>
            </div>
            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="secondary">{{
                        $t('common.close')
                    }}</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="revokeOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('devices.revoke') }}</DialogTitle>
                <DialogDescription>
                    {{
                        $t('devices.confirm_revoke', {
                            name: revoking?.name ?? '',
                        })
                    }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{
                        $t('common.cancel')
                    }}</Button>
                </DialogClose>
                <Button variant="destructive" @click="revoke">
                    {{ $t('devices.revoke') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
