<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import StoreController from '@/actions/App/Http/Controllers/Admin/StoreController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { Textarea } from '@/components/ui/textarea';
import type { Store } from '@/types';

const props = defineProps<{
    store: Store | null;
    locales: string[];
}>();

const title = computed(() => (props.store ? 'stores.edit' : 'stores.new'));

const form = computed(() =>
    props.store
        ? StoreController.update.form(props.store.id)
        : StoreController.store.form(),
);

const locale = ref(props.store?.locale ?? 'es');
const active = ref(props.store?.active ?? true);

const localeLabel = computed(() => trans(`language.${locale.value}`));

defineOptions({
    layout: (props: { store: Store | null }) => ({
        breadcrumbs: [
            {
                title: 'stores.title',
                href: StoreController.index(),
            },
            {
                title: props.store ? 'stores.edit' : 'stores.new',
                href: props.store
                    ? StoreController.edit.url(props.store.id)
                    : StoreController.create.url(),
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
            <div class="grid gap-2">
                <Label for="code">{{ $t('stores.code') }}</Label>
                <Input
                    id="code"
                    name="code"
                    class="mt-1 block w-full"
                    :default-value="store?.code ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.code" />
            </div>

            <div class="grid gap-2">
                <Label for="name">{{ $t('stores.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    :default-value="store?.name ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="phone">{{ $t('stores.phone') }}</Label>
                <Input
                    id="phone"
                    name="phone"
                    type="tel"
                    :default-value="store?.phone ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="tax_id">{{ $t('stores.tax_id') }}</Label>
                <Input
                    id="tax_id"
                    name="tax_id"
                    :default-value="store?.tax_id ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.tax_id" />
            </div>

            <div class="grid gap-2">
                <Label for="address">{{ $t('stores.address') }}</Label>
                <Textarea
                    id="address"
                    name="address"
                    :default-value="store?.address ?? ''"
                />
                <InputError class="mt-2" :message="errors.address" />
            </div>

            <div class="grid gap-2">
                <Label for="locale">{{ $t('stores.locale') }}</Label>
                <Select v-model="locale">
                    <SelectTrigger id="locale" class="w-full">
                        <SelectValue>{{ localeLabel }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="localeOption in locales"
                            :key="localeOption"
                            :value="localeOption"
                        >
                            {{ $t(`language.${localeOption}`) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <input type="hidden" name="locale" :value="locale" />
                <InputError class="mt-2" :message="errors.locale" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Switch id="active" v-model="active" />
                    <Label for="active">{{ $t('stores.active') }}</Label>
                    <input
                        type="hidden"
                        name="active"
                        :value="active ? '1' : '0'"
                    />
                </div>
                <InputError class="mt-2" :message="errors.active" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">{{ $t('common.save') }}</Button>
                <Button variant="secondary" as-child>
                    <Link :href="StoreController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
