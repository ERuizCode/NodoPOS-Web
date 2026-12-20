<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed, ref } from 'vue';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PermissionModule, RoleForm } from '@/types';

const props = defineProps<{
    role: RoleForm | null;
    modules: PermissionModule[];
}>();

const title = computed(() => (props.role ? 'roles.edit' : 'roles.new'));

const form = computed(() =>
    props.role
        ? RoleController.update.form(props.role.id)
        : RoleController.store.form(),
);

const selected = ref<string[]>(props.role?.permissions ?? []);

function toggle(name: string, checked: boolean | 'indeterminate') {
    selected.value =
        checked === true
            ? [...new Set([...selected.value, name])]
            : selected.value.filter((item) => item !== name);
}

defineOptions({
    layout: (props: { role: RoleForm | null }) => ({
        breadcrumbs: [
            {
                title: 'roles.title',
                href: RoleController.index(),
            },
            {
                title: props.role ? 'roles.edit' : 'roles.new',
                href: props.role
                    ? RoleController.edit.url(props.role.id)
                    : RoleController.create.url(),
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
            class="max-w-3xl space-y-6"
            v-slot="{ errors, processing }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="name" required>{{ $t('roles.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full max-w-xl"
                    :default-value="role?.name ?? ''"
                    :readonly="role?.is_base"
                    required
                    autocomplete="off"
                />
                <p v-if="role?.is_base" class="text-sm text-muted-foreground">
                    {{ $t('roles.base_name_hint') }}
                </p>
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label>{{ $t('roles.permissions') }}</Label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="module in modules"
                        :key="module.key"
                        class="grid content-start gap-2 rounded-md border p-4"
                    >
                        <h2 class="text-sm font-medium">{{ module.label }}</h2>
                        <div
                            v-for="permission in module.permissions"
                            :key="permission.name"
                            class="flex items-center gap-2"
                        >
                            <Checkbox
                                :id="`permission-${permission.name}`"
                                :model-value="
                                    selected.includes(permission.name)
                                "
                                @update:model-value="
                                    (checked) =>
                                        toggle(permission.name, checked)
                                "
                            />
                            <Label
                                :for="`permission-${permission.name}`"
                                class="font-normal"
                            >
                                {{ permission.label }}
                            </Label>
                        </div>
                    </div>
                </div>
                <input
                    v-for="permissionName in selected"
                    :key="permissionName"
                    type="hidden"
                    name="permissions[]"
                    :value="permissionName"
                />
                <input
                    v-if="selected.length === 0"
                    type="hidden"
                    name="permissions"
                    value=""
                />
                <InputError class="mt-2" :message="errors.permissions" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="RoleController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
