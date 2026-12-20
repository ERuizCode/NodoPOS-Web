<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Languages, Save } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import Heading from '@/components/Heading.vue';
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
import { Textarea } from '@/components/ui/textarea';

const props = defineProps<{
    settings: {
        business_name: string | null;
        receipt_header: string | null;
        receipt_footer: string | null;
        default_tax_rate: string;
        default_locale: string;
        logo_type: string;
        out_of_stock: string;
        receipt_print: string;
    };
    locales: string[];
}>();

const logoType = ref(props.settings.logo_type);
const logoTypes = ['nodopos', 'initials', 'icon', 'image'] as const;
const page = usePage();
const branding = computed(() => page.props.branding);
const locale = ref(props.settings.default_locale);
const localeLabel = computed(() => trans(`language.${locale.value}`));

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'business.title', href: SettingsController.edit() },
        ],
    },
});
</script>

<template>
    <Head :title="$t('business.title')" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="$t('business.title')"
            :description="$t('business.receipt_help')"
        />

        <Form
            v-bind="SettingsController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
            :options="{ preserveScroll: true }"
        >
            <RequiredNote />
            <div class="grid gap-2">
                <Label for="business_name">{{
                    $t('business.business_name')
                }}</Label>
                <Input
                    id="business_name"
                    name="business_name"
                    :default-value="settings.business_name ?? ''"
                    maxlength="120"
                    autocomplete="off"
                />
                <InputError :message="errors.business_name" />
            </div>

            <div class="grid gap-2">
                <Label>{{ $t('business.logo') }}</Label>
                <div class="flex items-center gap-4">
                    <img
                        v-if="
                            branding.logo_type === 'image' && branding.logo_url
                        "
                        :src="branding.logo_url"
                        alt=""
                        class="size-12 rounded-md object-cover"
                    />
                    <div class="flex flex-wrap gap-4">
                        <label
                            v-for="type in logoTypes"
                            :key="type"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                v-model="logoType"
                                type="radio"
                                name="logo_type"
                                :value="type"
                            />
                            {{ $t(`business.logo_type.${type}`) }}
                        </label>
                    </div>
                </div>
                <Input
                    v-if="logoType === 'image'"
                    id="logo"
                    name="logo"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    :aria-label="$t('business.logo_upload')"
                />
                <p class="text-sm text-muted-foreground">
                    {{ $t('business.logo_help') }}
                </p>
                <InputError :message="errors.logo" />
                <InputError :message="errors.logo_type" />
            </div>

            <div class="grid gap-2">
                <Label for="receipt_header">{{
                    $t('business.receipt_header')
                }}</Label>
                <Textarea
                    id="receipt_header"
                    name="receipt_header"
                    :default-value="settings.receipt_header ?? ''"
                    maxlength="300"
                />
                <InputError :message="errors.receipt_header" />
            </div>

            <div class="grid gap-2">
                <Label for="receipt_footer">{{
                    $t('business.receipt_footer')
                }}</Label>
                <Textarea
                    id="receipt_footer"
                    name="receipt_footer"
                    aria-describedby="receipt_footer-help"
                    :default-value="settings.receipt_footer ?? ''"
                    maxlength="300"
                />
                <p
                    id="receipt_footer-help"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('business.receipt_footer_help') }}
                </p>
                <InputError :message="errors.receipt_footer" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-2">
                    <Label for="default_tax_rate" required>{{
                        $t('business.default_tax_rate')
                    }}</Label>
                    <Input
                        id="default_tax_rate"
                        name="default_tax_rate"
                        type="text"
                        inputmode="decimal"
                        aria-describedby="default_tax_rate-help"
                        :default-value="settings.default_tax_rate"
                        required
                        autocomplete="off"
                    />
                    <p
                        id="default_tax_rate-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('business.default_tax_rate_help') }}
                    </p>
                    <InputError :message="errors.default_tax_rate" />
                </div>

                <div class="grid content-start gap-2">
                    <Label for="default_locale">{{
                        $t('business.default_locale')
                    }}</Label>
                    <Select v-model="locale">
                        <SelectTrigger
                            id="default_locale"
                            class="w-full"
                            aria-describedby="default_locale-help"
                        >
                            <span class="flex items-center gap-2">
                                <Languages
                                    class="size-4 text-muted-foreground"
                                />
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
                    <input
                        type="hidden"
                        name="default_locale"
                        :value="locale"
                    />
                    <p
                        id="default_locale-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('business.default_locale_help') }}
                    </p>
                    <InputError :message="errors.default_locale" />
                </div>
            </div>

            <fieldset class="grid gap-2" aria-describedby="out_of_stock-help">
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('business.out_of_stock') }}
                </legend>
                <div class="flex flex-wrap gap-4">
                    <label
                        v-for="mode in ['warn', 'block']"
                        :key="mode"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            type="radio"
                            name="out_of_stock"
                            :value="mode"
                            :checked="settings.out_of_stock === mode"
                        />
                        {{ $t(`business.out_of_stock_${mode}`) }}
                    </label>
                </div>
                <p id="out_of_stock-help" class="text-sm text-muted-foreground">
                    {{ $t('business.out_of_stock_help') }}
                </p>
                <InputError :message="errors.out_of_stock" />
            </fieldset>

            <fieldset class="grid gap-2" aria-describedby="receipt_print-help">
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('business.receipt_print') }}
                </legend>
                <div class="flex flex-wrap gap-4">
                    <label
                        v-for="mode in ['ask', 'always', 'never']"
                        :key="mode"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            type="radio"
                            name="receipt_print"
                            :value="mode"
                            :checked="settings.receipt_print === mode"
                        />
                        {{ $t(`business.receipt_print_${mode}`) }}
                    </label>
                </div>
                <p
                    id="receipt_print-help"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('business.receipt_print_help') }}
                </p>
                <InputError :message="errors.receipt_print" />
            </fieldset>

            <Button :disabled="processing">
                <Save aria-hidden="true" />
                {{ $t('common.save') }}
            </Button>
        </Form>
    </div>
</template>
