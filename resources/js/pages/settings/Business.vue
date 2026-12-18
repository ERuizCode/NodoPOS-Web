<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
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
import { Textarea } from '@/components/ui/textarea';

const props = defineProps<{
    settings: {
        business_name: string | null;
        receipt_header: string | null;
        receipt_footer: string | null;
        default_tax_rate: string;
        default_locale: string;
    };
    locales: string[];
}>();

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

    <h1 class="sr-only">{{ $t('business.title') }}</h1>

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
                    <Label for="default_tax_rate">{{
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

            <Button :disabled="processing">{{ $t('common.save') }}</Button>
        </Form>
    </div>
</template>
