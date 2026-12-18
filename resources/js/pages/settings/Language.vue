<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import LanguageSelector from '@/components/LanguageSelector.vue';
import { edit } from '@/routes/language';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'language.title', href: edit() }],
    },
});
</script>

<template>
    <Head :title="$t('language.title')" />

    <h1 class="sr-only">{{ $t('language.title') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('language.title')"
            :description="$t('language.description')"
        />
        <LanguageSelector />
    </div>
</template>
