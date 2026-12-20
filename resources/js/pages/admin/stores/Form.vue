<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Languages, Save } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import StoreController from '@/actions/App/Http/Controllers/Admin/StoreController';
import Heading from '@/components/Heading.vue';
import { codeFromName, nextCode } from '@/lib/code';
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
import { Textarea } from '@/components/ui/textarea';
import type { Store } from '@/types';

const props = defineProps<{
    store: Store | null;
    locales: string[];
    defaultLocale?: string;
    takenCodes?: string[];
    codeLocked?: boolean;
}>();

const title = computed(() => (props.store ? 'stores.edit' : 'stores.new'));

const form = computed(() =>
    props.store
        ? StoreController.update.form(props.store.id)
        : StoreController.store.form(),
);

const code = ref(props.store?.code ?? nextCode('T', props.takenCodes ?? []));
const name = ref(props.store?.name ?? '');
// Only a hint: the code stays T01, T02… unless the user types the suggestion.
const suggestion = computed(() =>
    props.store ? null : codeFromName(name.value, props.takenCodes ?? []),
);

const locale = ref(props.store?.locale ?? props.defaultLocale ?? 'es');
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
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="name" required>{{ $t('stores.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    v-model="name"
                    class="mt-1 block w-full"
                    aria-describedby="name-help"
                    required
                    autocomplete="off"
                />
                <p id="name-help" class="text-sm text-muted-foreground">
                    {{ $t('stores.name_help') }}
                </p>
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="code" required>{{ $t('stores.code') }}</Label>
                <Input
                    id="code"
                    name="code"
                    v-model="code"
                    class="mt-1 block w-full"
                    aria-describedby="code-help"
                    :readonly="codeLocked"
                    required
                    autocomplete="off"
                />
                <p id="code-help" class="text-sm text-muted-foreground">
                    {{
                        $t(
                            codeLocked
                                ? 'stores.code_locked'
                                : 'stores.code_help',
                        )
                    }}
                </p>
                <p
                    v-if="suggestion && suggestion !== code"
                    class="text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {{ $t('stores.code_suggestion', { code: suggestion }) }}
                </p>
                <InputError class="mt-2" :message="errors.code" />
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
                <Label for="legal_name">{{ $t('cfdi.legal_name') }}</Label>
                <Input
                    id="legal_name"
                    name="legal_name"
                    :default-value="store?.legal_name ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.legal_name" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="tax_regime">{{ $t('cfdi.tax_regime') }}</Label>
                    <Input
                        id="tax_regime"
                        name="tax_regime"
                        :default-value="store?.tax_regime ?? ''"
                        autocomplete="off"
                        inputmode="numeric"
                        maxlength="3"
                        placeholder="601"
                    />
                    <InputError class="mt-2" :message="errors.tax_regime" />
                </div>
                <div class="grid gap-2">
                    <Label for="postal_code">{{
                        $t('cfdi.expedition_postal_code')
                    }}</Label>
                    <Input
                        id="postal_code"
                        name="postal_code"
                        :default-value="store?.postal_code ?? ''"
                        autocomplete="off"
                        inputmode="numeric"
                        maxlength="5"
                    />
                    <InputError class="mt-2" :message="errors.postal_code" />
                </div>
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
                        <span class="flex items-center gap-2">
                            <Languages class="size-4 text-muted-foreground" />
                            <SelectValue>{{ localeLabel }}</SelectValue>
                        </span>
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
                    <Switch
                        id="active"
                        aria-describedby="active-help"
                        v-model="active"
                    />
                    <Label for="active">{{ $t('stores.active_label') }}</Label>
                    <input
                        type="hidden"
                        name="active"
                        :value="active ? '1' : '0'"
                    />
                </div>
                <p id="active-help" class="text-sm text-muted-foreground">
                    {{ $t('stores.active_help') }}
                </p>
                <InputError class="mt-2" :message="errors.active" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="StoreController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
