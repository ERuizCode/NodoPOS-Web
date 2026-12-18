<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import LanguageSelector from '@/components/LanguageSelector.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'settings.nav.appearance', href: edit() }],
    },
});
</script>

<template>
    <Head :title="$t('settings.nav.appearance')" />

    <h1 class="sr-only">{{ $t('settings.nav.appearance') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('settings.appearance.title')"
            :description="$t('settings.appearance.description')"
        />
        <AppearanceTabs />
    </div>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('language.title')"
            :description="$t('language.description')"
        />
        <LanguageSelector />
    </div>
</template>
