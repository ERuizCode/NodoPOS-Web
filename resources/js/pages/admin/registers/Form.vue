<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { trans, wTrans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import RegisterController from '@/actions/App/Http/Controllers/Admin/RegisterController';
import Heading from '@/components/Heading.vue';
import { nextCode } from '@/lib/code';
import InputError from '@/components/InputError.vue';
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
import { Switch } from '@/components/ui/switch';
import type { Register, Store } from '@/types';

const props = defineProps<{
    register: Register | null;
    stores: Pick<Store, 'id' | 'code' | 'name'>[];
    takenCodes?: Record<string, string[]>;
    codeLocked?: boolean;
}>();

const title = computed(() =>
    props.register ? 'registers.edit' : 'registers.new',
);

const form = computed(() =>
    props.register
        ? RegisterController.update.form(props.register.id)
        : RegisterController.store.form(),
);

const storeId = ref(props.register?.store_id ?? '');
const code = ref(
    props.register?.code ??
        nextCode('C', props.takenCodes?.[storeId.value] ?? []),
);
const name = ref(props.register?.name ?? '');
const codeTouched = ref(false);
const nameTouched = ref(false);

watch(storeId, (value) => {
    if (!props.register && !codeTouched.value) {
        code.value = nextCode('C', props.takenCodes?.[value] ?? []);
    }
});

const active = ref(props.register?.active ?? true);

const suggestedName = computed(() => {
    const match = /^C(\d+)$/i.exec(code.value);

    return props.register || !match
        ? null
        : // wTrans keeps it reactive, so the name fills in once the translations load.
          wTrans('registers.default_name', {
              number: String(Number(match[1])),
          }).value;
});

// New registers are named after their code (C02 -> Caja 2) until the user types a name.
watch(
    suggestedName,
    (value) => {
        if (value && !nameTouched.value) {
            name.value = value;
        }
    },
    { immediate: true },
);

const storeLabel = computed(() => {
    const store = props.stores.find((option) => option.id === storeId.value);

    return store ? `${store.code} - ${store.name}` : trans('Select');
});

defineOptions({
    layout: (props: { register: Register | null }) => ({
        breadcrumbs: [
            {
                title: 'registers.title',
                href: RegisterController.index(),
            },
            {
                title: props.register ? 'registers.edit' : 'registers.new',
                href: props.register
                    ? RegisterController.edit.url(props.register.id)
                    : RegisterController.create.url(),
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
                <Label for="store_id" required>{{
                    $t('registers.store')
                }}</Label>
                <Select v-model="storeId">
                    <SelectTrigger id="store_id" class="w-full">
                        <SelectValue>{{ storeLabel }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="store in stores"
                            :key="store.id"
                            :value="store.id"
                        >
                            {{ store.code }} - {{ store.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <input type="hidden" name="store_id" :value="storeId" />
                <InputError class="mt-2" :message="errors.store_id" />
            </div>

            <div class="grid gap-2">
                <Label for="code" required>{{ $t('registers.code') }}</Label>
                <Input
                    id="code"
                    name="code"
                    v-model="code"
                    class="mt-1 block w-full"
                    aria-describedby="code-help"
                    :readonly="codeLocked"
                    required
                    autocomplete="off"
                    @input="codeTouched = true"
                />
                <p id="code-help" class="text-sm text-muted-foreground">
                    {{
                        $t(
                            codeLocked
                                ? 'registers.code_locked'
                                : 'registers.code_help',
                        )
                    }}
                </p>
                <InputError class="mt-2" :message="errors.code" />
            </div>

            <div class="grid gap-2">
                <Label for="name" required>{{ $t('registers.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    v-model="name"
                    class="mt-1 block w-full"
                    required
                    autocomplete="off"
                    aria-describedby="name-help"
                    @input="nameTouched = true"
                />
                <p id="name-help" class="text-sm text-muted-foreground">
                    {{ $t('registers.name_help') }}
                </p>
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Switch
                        id="active"
                        aria-describedby="active-help"
                        v-model="active"
                    />
                    <Label for="active">{{
                        $t('registers.active_label')
                    }}</Label>
                    <input
                        type="hidden"
                        name="active"
                        :value="active ? '1' : '0'"
                    />
                </div>
                <p id="active-help" class="text-sm text-muted-foreground">
                    {{ $t('registers.active_help') }}
                </p>
                <InputError class="mt-2" :message="errors.active" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="RegisterController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
