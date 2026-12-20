<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import type { OpenRegister, RoleOption, Store, UserForm } from '@/types';

const props = defineProps<{
    openRegister: OpenRegister | null;
    user: UserForm | null;
    roles: RoleOption[];
    stores: Pick<Store, 'id' | 'code' | 'name'>[];
    locales: string[];
    isSelf: boolean;
    actorIsAdmin: boolean;
}>();

const title = computed(() => (props.user ? 'users.edit' : 'users.new'));

const form = computed(() =>
    props.user
        ? UserController.update.form(props.user.id)
        : UserController.store.form(),
);

const locale = ref(props.user?.locale ?? 'default');
const active = ref(props.user?.active ?? true);
const selectedRoles = ref<string[]>(props.user?.roles ?? []);
const selectedStores = ref<string[]>(props.user?.stores ?? []);

const localeLabel = computed(() =>
    locale.value === 'default'
        ? trans('users.default_locale')
        : trans(`language.${locale.value}`),
);

function toggleValue(
    list: string[],
    value: string,
    checked: boolean | 'indeterminate',
): string[] {
    return checked === true
        ? [...new Set([...list, value])]
        : list.filter((item) => item !== value);
}

function toggleRole(name: string, checked: boolean | 'indeterminate') {
    selectedRoles.value = toggleValue(selectedRoles.value, name, checked);
}

function toggleStore(id: string, checked: boolean | 'indeterminate') {
    selectedStores.value = toggleValue(selectedStores.value, id, checked);
}

defineOptions({
    layout: (props: { user: UserForm | null }) => ({
        breadcrumbs: [
            {
                title: 'users.title',
                href: UserController.index(),
            },
            {
                title: props.user ? 'users.edit' : 'users.new',
                href: props.user
                    ? UserController.edit.url(props.user.id)
                    : UserController.create.url(),
            },
        ],
    }),
});
</script>

<template>
    <Head :title="$t(title)" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading :title="$t(title)" />

        <Form
            v-bind="form"
            class="max-w-xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="name" required>{{ $t('users.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    :default-value="user?.name ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email" required>{{ $t('users.email') }}</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    class="mt-1 block w-full"
                    :default-value="user?.email ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password" :required="!user">{{
                    $t('users.password')
                }}</Label>
                <Input
                    id="password"
                    name="password"
                    type="password"
                    class="mt-1 block w-full"
                    :required="!user"
                    autocomplete="new-password"
                />
                <p v-if="user" class="text-sm text-muted-foreground">
                    {{ $t('users.password_hint') }}
                </p>
                <InputError class="mt-2" :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation" :required="!user">{{
                    $t('users.password_confirmation')
                }}</Label>
                <Input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    class="mt-1 block w-full"
                    :required="!user"
                    autocomplete="new-password"
                />
            </div>

            <div class="grid gap-2">
                <Label for="pin">{{ $t('pin.title') }}</Label>
                <Input
                    id="pin"
                    name="pin"
                    type="password"
                    inputmode="numeric"
                    pattern="\d{4,6}"
                    maxlength="6"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    :placeholder="$t('pin.hint')"
                />
                <p v-if="user" class="text-sm text-muted-foreground">
                    {{ $t(user.has_pin ? 'pin.is_set' : 'pin.not_set') }}
                </p>
                <div v-if="user?.has_pin" class="flex items-center gap-2">
                    <input
                        id="clear_pin"
                        name="clear_pin"
                        type="checkbox"
                        value="1"
                    />
                    <Label for="clear_pin" class="font-normal">
                        {{ $t('pin.clear') }}
                    </Label>
                </div>
                <InputError class="mt-2" :message="errors.pin" />
            </div>

            <div class="grid gap-2">
                <Label for="locale">{{ $t('users.locale') }}</Label>
                <Select v-model="locale">
                    <SelectTrigger id="locale" class="w-full">
                        <SelectValue>{{ localeLabel }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="default">
                            {{ $t('users.default_locale') }}
                        </SelectItem>
                        <SelectItem
                            v-for="localeOption in locales"
                            :key="localeOption"
                            :value="localeOption"
                        >
                            {{ $t(`language.${localeOption}`) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <input
                    type="hidden"
                    name="locale"
                    :value="locale === 'default' ? '' : locale"
                />
                <InputError class="mt-2" :message="errors.locale" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Switch
                        id="active"
                        aria-describedby="active-help"
                        v-model="active"
                        :disabled="isSelf"
                    />
                    <Label for="active">{{ $t('users.active_label') }}</Label>
                    <input
                        type="hidden"
                        name="active"
                        :value="active ? '1' : '0'"
                    />
                </div>
                <p id="active-help" class="text-sm text-muted-foreground">
                    {{ $t('users.active_help') }}
                </p>
                <div
                    v-if="openRegister"
                    class="flex flex-wrap items-center gap-3 rounded-md border p-3 text-sm"
                >
                    <span class="flex-1">{{
                        $t('users.open_register_notice', {
                            register: openRegister.name,
                        })
                    }}</span>
                    <Button
                        v-if="openRegister.can_close"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <Link
                            :href="
                                RegisterSessionController.closeView(
                                    openRegister.id,
                                )
                            "
                        >
                            {{ $t('users.close_register') }}
                        </Link>
                    </Button>
                </div>
                <InputError class="mt-2" :message="errors.active" />
            </div>

            <div class="grid gap-2">
                <Label>{{ $t('users.roles') }}</Label>
                <div class="grid gap-2">
                    <div
                        v-for="role in roles"
                        :key="role.name"
                        class="flex items-center gap-2"
                    >
                        <Checkbox
                            :id="`role-${role.name}`"
                            :model-value="selectedRoles.includes(role.name)"
                            :disabled="
                                isSelf ||
                                (role.name === 'admin' && !actorIsAdmin)
                            "
                            @update:model-value="
                                (checked) => toggleRole(role.name, checked)
                            "
                        />
                        <Label :for="`role-${role.name}`" class="font-normal">
                            {{ role.label }}
                        </Label>
                    </div>
                </div>
                <input
                    v-for="roleName in selectedRoles"
                    :key="roleName"
                    type="hidden"
                    name="roles[]"
                    :value="roleName"
                />
                <input
                    v-if="selectedRoles.length === 0"
                    type="hidden"
                    name="roles"
                    value=""
                />
                <InputError class="mt-2" :message="errors.roles" />
            </div>

            <div class="grid gap-2">
                <Label>{{ $t('users.stores') }}</Label>
                <div class="grid gap-2">
                    <div
                        v-for="store in stores"
                        :key="store.id"
                        class="flex items-center gap-2"
                    >
                        <Checkbox
                            :id="`store-${store.id}`"
                            :model-value="selectedStores.includes(store.id)"
                            @update:model-value="
                                (checked) => toggleStore(store.id, checked)
                            "
                        />
                        <Label :for="`store-${store.id}`" class="font-normal">
                            {{ store.code }} - {{ store.name }}
                        </Label>
                    </div>
                </div>
                <input
                    v-for="storeId in selectedStores"
                    :key="storeId"
                    type="hidden"
                    name="stores[]"
                    :value="storeId"
                />
                <input
                    v-if="selectedStores.length === 0"
                    type="hidden"
                    name="stores"
                    value=""
                />
                <InputError class="mt-2" :message="errors.stores" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="UserController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
