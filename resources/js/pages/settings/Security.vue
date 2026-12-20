<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    hasPin: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'settings.security.title',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head :title="$t('settings.security.title')" />

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('settings.security.update_password')"
            :description="$t('settings.security.description')"
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="current_password" required>{{
                    $t('settings.security.current_password')
                }}</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="mt-1 block w-full"
                    autocomplete="current-password"
                    :placeholder="$t('settings.security.current_password')"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password" required>{{
                    $t('settings.security.new_password')
                }}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    :placeholder="$t('settings.security.new_password')"
                    :passwordrules="props.passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation" required>{{
                    $t('common.confirm_password')
                }}</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    :placeholder="$t('common.confirm_password')"
                    :passwordrules="props.passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
            </div>
        </Form>

        <Heading
            variant="small"
            :title="$t('pin.title')"
            :description="$t('pin.description')"
        />

        <p class="text-sm text-muted-foreground">
            {{ $t(props.hasPin ? 'pin.is_set' : 'pin.not_set') }}
        </p>

        <Form
            v-bind="SecurityController.updatePin.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="['pin', 'pin_confirmation', 'current_password']"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="pin_current_password" required>{{
                    $t('pin.current_password')
                }}</Label>
                <PasswordInput
                    id="pin_current_password"
                    name="current_password"
                    class="mt-1 block w-full"
                    autocomplete="current-password"
                    :placeholder="$t('pin.current_password')"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="pin" required>{{ $t('pin.pin') }}</Label>
                <Input
                    id="pin"
                    name="pin"
                    type="password"
                    inputmode="numeric"
                    pattern="\d{4,6}"
                    maxlength="6"
                    class="mt-1 block w-full"
                    autocomplete="off"
                    :placeholder="$t('pin.hint')"
                />
                <InputError :message="errors.pin" />
            </div>

            <div class="grid gap-2">
                <Label for="pin_confirmation" required>{{
                    $t('pin.pin_confirmation')
                }}</Label>
                <Input
                    id="pin_confirmation"
                    name="pin_confirmation"
                    type="password"
                    inputmode="numeric"
                    maxlength="6"
                    class="mt-1 block w-full"
                    autocomplete="off"
                />
                <InputError :message="errors.pin_confirmation" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-pin-button">
                    {{ $t('pin.save') }}
                </Button>
            </div>
        </Form>
    </div>
</template>
