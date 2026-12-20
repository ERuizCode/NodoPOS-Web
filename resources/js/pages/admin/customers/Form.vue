<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Customer } from '@/types';

const props = defineProps<{
    customer: Customer | null;
    canManageCredit: boolean;
}>();

const title = computed(() =>
    props.customer ? 'customers.edit' : 'customers.new',
);

const form = computed(() =>
    props.customer
        ? CustomerController.update.form(props.customer.id)
        : CustomerController.store.form(),
);

defineOptions({
    layout: (props: { customer: Customer | null }) => ({
        breadcrumbs: [
            {
                title: 'customers.title',
                href: CustomerController.index(),
            },
            {
                title: props.customer ? 'customers.edit' : 'customers.new',
                href: props.customer
                    ? CustomerController.edit.url(props.customer.id)
                    : CustomerController.create.url(),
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
                <Label for="name" required>{{ $t('customers.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    :default-value="customer?.name ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="tax_id">{{ $t('customers.tax_id') }}</Label>
                <Input
                    id="tax_id"
                    name="tax_id"
                    :default-value="customer?.tax_id ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.tax_id" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ $t('customers.email') }}</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    :default-value="customer?.email ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="phone">{{ $t('customers.phone') }}</Label>
                <Input
                    id="phone"
                    name="phone"
                    type="tel"
                    :default-value="customer?.phone ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="address">{{ $t('customers.address') }}</Label>
                <Textarea
                    id="address"
                    name="address"
                    :default-value="customer?.address ?? ''"
                />
                <InputError class="mt-2" :message="errors.address" />
            </div>

            <fieldset class="grid gap-4 rounded-md border p-4">
                <legend class="px-1 text-sm font-medium">
                    {{ $t('cfdi.section') }}
                </legend>
                <p class="text-xs text-muted-foreground">
                    {{ $t('cfdi.customer_help') }}
                </p>
                <div class="grid gap-2">
                    <Label for="legal_name">{{ $t('cfdi.legal_name') }}</Label>
                    <Input
                        id="legal_name"
                        name="legal_name"
                        :default-value="customer?.legal_name ?? ''"
                        autocomplete="off"
                    />
                    <InputError class="mt-2" :message="errors.legal_name" />
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="tax_regime">{{
                            $t('cfdi.tax_regime')
                        }}</Label>
                        <Input
                            id="tax_regime"
                            name="tax_regime"
                            :default-value="customer?.tax_regime ?? ''"
                            autocomplete="off"
                            inputmode="numeric"
                            maxlength="3"
                            placeholder="616"
                        />
                        <InputError class="mt-2" :message="errors.tax_regime" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="tax_postal_code">{{
                            $t('cfdi.postal_code')
                        }}</Label>
                        <Input
                            id="tax_postal_code"
                            name="tax_postal_code"
                            :default-value="customer?.tax_postal_code ?? ''"
                            autocomplete="off"
                            inputmode="numeric"
                            maxlength="5"
                        />
                        <InputError
                            class="mt-2"
                            :message="errors.tax_postal_code"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="cfdi_use">{{ $t('cfdi.cfdi_use') }}</Label>
                        <Input
                            id="cfdi_use"
                            name="cfdi_use"
                            :default-value="customer?.cfdi_use ?? ''"
                            autocomplete="off"
                            maxlength="4"
                            placeholder="G03"
                        />
                        <InputError class="mt-2" :message="errors.cfdi_use" />
                    </div>
                </div>
            </fieldset>
            <div class="grid gap-2">
                <Label for="notes">{{ $t('customers.notes') }}</Label>
                <Textarea
                    id="notes"
                    name="notes"
                    :default-value="customer?.notes ?? ''"
                />
                <InputError class="mt-2" :message="errors.notes" />
            </div>

            <div v-if="canManageCredit" class="grid gap-2">
                <Label for="credit_limit">{{ $t('credit.limit') }}</Label>
                <Input
                    id="credit_limit"
                    name="credit_limit"
                    type="text"
                    inputmode="decimal"
                    class="max-w-48"
                    aria-describedby="credit-limit-help"
                    :default-value="customer?.credit_limit ?? '0.00'"
                    autocomplete="off"
                />
                <p id="credit-limit-help" class="text-xs text-muted-foreground">
                    {{ $t('credit.limit_help') }}
                </p>
                <InputError class="mt-2" :message="errors.credit_limit" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="CustomerController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
