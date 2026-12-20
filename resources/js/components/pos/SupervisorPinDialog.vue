<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import PosController from '@/actions/App/Http/Controllers/PosController';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const props = defineProps<{
    supervisors?: { id: string; name: string }[];
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{ authorized: [] }>();

const authSupervisor = ref('');
const authPin = ref('');
const authErrors = ref<Record<string, string>>({});
const authProcessing = ref(false);

watch(open, (value) => {
    if (value) {
        authSupervisor.value = '';
        authPin.value = '';
        authErrors.value = {};
        router.reload({ only: ['supervisors'] });
    }
});

const supervisorName = computed(
    () =>
        props.supervisors?.find((item) => item.id === authSupervisor.value)
            ?.name ?? '',
);

const submitAuthorization = () => {
    if (authSupervisor.value === '') {
        authErrors.value = { supervisor_id: trans('pos.choose_supervisor') };

        return;
    }

    router.post(
        PosController.authorizeDiscount.url(),
        { supervisor_id: authSupervisor.value, pin: authPin.value },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => (authProcessing.value = true),
            onFinish: () => (authProcessing.value = false),
            onError: (bag) => {
                authErrors.value = bag;
                authPin.value = '';
            },
            onSuccess: () => {
                open.value = false;
                emit('authorized');
            },
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('pos.request_authorization') }}</DialogTitle>
                <DialogDescription>
                    {{ $t('pos.authorization_help') }}
                </DialogDescription>
            </DialogHeader>
            <form class="grid gap-4" @submit.prevent="submitAuthorization">
                <RequiredNote />
                <p
                    v-if="supervisors && supervisors.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('pos.no_supervisors') }}
                </p>
                <div class="grid gap-2">
                    <Label for="auth-supervisor" required>{{
                        $t('pos.supervisor')
                    }}</Label>
                    <Select v-model="authSupervisor">
                        <SelectTrigger id="auth-supervisor" class="w-full">
                            <SelectValue
                                :placeholder="$t('pos.choose_supervisor')"
                                >{{ supervisorName }}</SelectValue
                            >
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="supervisor in supervisors ?? []"
                                :key="supervisor.id"
                                :value="supervisor.id"
                            >
                                {{ supervisor.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="authErrors.supervisor_id"
                        class="text-sm text-red-600"
                    >
                        {{ authErrors.supervisor_id }}
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label for="auth-pin" required>{{ $t('pin.pin') }}</Label>
                    <Input
                        id="auth-pin"
                        v-model="authPin"
                        type="password"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="6"
                        required
                    />
                    <p v-if="authErrors.pin" class="text-sm text-red-600">
                        {{ authErrors.pin }}
                    </p>
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">{{
                            $t('common.cancel')
                        }}</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="authProcessing">{{
                        $t('pos.authorize')
                    }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
