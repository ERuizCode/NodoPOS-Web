<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LockOpen } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import OpenSessionsTable from '@/components/OpenSessionsTable.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { OpenSession, RegisterOption } from '@/types';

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
    registers: RegisterOption[];
    openSessions: OpenSession[];
}>();

const registerId = ref('');

const registerLabel = computed(
    () =>
        props.registers.find((option) => option.id === registerId.value)
            ?.label ?? trans('register_sessions.select_register'),
);
</script>

<template>
    <Head :title="$t('register_sessions.title')" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading :title="$t('register_sessions.open')" />

        <p v-if="registers.length === 0" class="text-sm text-muted-foreground">
            {{ $t('register_sessions.no_registers') }}
        </p>

        <Form
            v-else
            v-bind="RegisterSessionController.open.form()"
            class="max-w-xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="register_id" required>{{
                    $t('register_sessions.register')
                }}</Label>
                <Select v-model="registerId">
                    <SelectTrigger id="register_id" class="w-full">
                        <SelectValue>{{ registerLabel }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in registers"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <input type="hidden" name="register_id" :value="registerId" />
                <InputError class="mt-2" :message="errors.register_id" />
            </div>

            <div class="grid gap-2">
                <Label for="opening_float" required>{{
                    $t('register_sessions.opening_float')
                }}</Label>
                <Input
                    id="opening_float"
                    name="opening_float"
                    type="number"
                    min="0"
                    max="9999999"
                    step="0.01"
                    inputmode="decimal"
                    class="mt-1 block w-full"
                    default-value="0.00"
                    required
                />
                <InputError class="mt-2" :message="errors.opening_float" />
            </div>

            <Button :disabled="processing">
                <LockOpen aria-hidden="true" />
                {{ $t('register_sessions.open') }}
            </Button>
        </Form>

        <OpenSessionsTable :sessions="openSessions" />
    </div>
</template>
