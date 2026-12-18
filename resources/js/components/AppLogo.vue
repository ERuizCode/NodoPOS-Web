<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Store } from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
const branding = computed(() => page.props.branding);
</script>

<template>
    <img
        v-if="branding.logo_type === 'image' && branding.logo_url"
        :src="branding.logo_url"
        alt=""
        class="aspect-square size-8 rounded-md object-cover"
    />
    <div
        v-else
        class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
    >
        <span
            v-if="branding.logo_type === 'initials'"
            class="text-xs font-semibold"
            >{{ branding.initials }}</span
        >
        <Store v-else-if="branding.logo_type === 'icon'" class="size-5" />
        <AppLogoIcon
            v-else
            class="size-5 fill-current text-white dark:text-black"
        />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            branding.name
        }}</span>
    </div>
</template>
