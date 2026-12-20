<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/Admin/CategoryController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Category } from '@/types';

const props = defineProps<{
    category: Category | null;
}>();

const title = computed(() =>
    props.category ? 'categories.edit' : 'categories.new',
);

const form = computed(() =>
    props.category
        ? CategoryController.update.form(props.category.id)
        : CategoryController.store.form(),
);

defineOptions({
    layout: (props: { category: Category | null }) => ({
        breadcrumbs: [
            {
                title: 'categories.title',
                href: CategoryController.index(),
            },
            {
                title: props.category ? 'categories.edit' : 'categories.new',
                href: props.category
                    ? CategoryController.edit.url(props.category.id)
                    : CategoryController.create.url(),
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
                <Label for="name" required>{{ $t('common.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    :default-value="category?.name ?? ''"
                    required
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="description">{{
                    $t('categories.description')
                }}</Label>
                <Textarea
                    id="description"
                    name="description"
                    :default-value="category?.description ?? ''"
                />
                <InputError class="mt-2" :message="errors.description" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing">
                    <Save aria-hidden="true" />
                    {{ $t('common.save') }}
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="CategoryController.index()">
                        {{ $t('common.cancel') }}
                    </Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
