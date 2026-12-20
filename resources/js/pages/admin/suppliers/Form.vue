<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed } from 'vue';
import SupplierController from '@/actions/App/Http/Controllers/Admin/SupplierController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Supplier } from '@/types';

const props = defineProps<{
    supplier: Supplier | null;
}>();

const title = computed(() =>
    props.supplier ? 'suppliers.edit' : 'suppliers.new',
);

const form = computed(() =>
    props.supplier
        ? SupplierController.update.form(props.supplier.id)
        : SupplierController.store.form(),
);

defineOptions({
    layout: (props: { supplier: Supplier | null }) => ({
        breadcrumbs: [
            {
                title: 'suppliers.title',
                href: SupplierController.index(),
            },
            {
                title: props.supplier ? 'suppliers.edit' : 'suppliers.new',
                href: props.supplier
                    ? SupplierController.edit.url(props.supplier.id)
                    : SupplierController.create.url(),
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
                <Label for="name" required>{{ $t('suppliers.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    :default-value="supplier?.name ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="tax_id">{{ $t('suppliers.tax_id') }}</Label>
                <Input
                    id="tax_id"
                    name="tax_id"
                    :default-value="supplier?.tax_id ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.tax_id" />
            </div>

            <div class="grid gap-2">
                <Label for="contact_name">{{
                    $t('suppliers.contact_name')
                }}</Label>
                <Input
                    id="contact_name"
                    name="contact_name"
                    :default-value="supplier?.contact_name ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.contact_name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ $t('suppliers.email') }}</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    :default-value="supplier?.email ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="phone">{{ $t('suppliers.phone') }}</Label>
                <Input
                    id="phone"
                    name="phone"
                    type="tel"
                    :default-value="supplier?.phone ?? ''"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.phone" />
            </div>

            <div class="grid gap-2">
                <Label for="address">{{ $t('suppliers.address') }}</Label>
                <Textarea
                    id="address"
                    name="address"
                    :default-value="supplier?.address ?? ''"
                />
                <InputError class="mt-2" :message="errors.address" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="SupplierController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
