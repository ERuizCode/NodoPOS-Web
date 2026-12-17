<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginationLink } from '@/types';

defineProps<{
    links: PaginationLink[];
}>();

// Laravel's translated labels carry HTML entities; render them as plain text.
const label = (value: string) =>
    value.replace('&laquo;', '«').replace('&raquo;', '»');
</script>

<template>
    <!-- Laravel adds previous and next links, so more than 3 links means more than one page. -->
    <nav
        v-if="links.length > 3"
        :aria-label="$t('Pagination Navigation')"
        class="flex flex-wrap items-center gap-1"
    >
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                class="rounded-md border px-3 py-1 text-sm"
                :class="
                    link.active
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-accent'
                "
            >
                <span>{{ label(link.label) }}</span>
            </Link>
            <span v-else class="rounded-md border px-3 py-1 text-sm opacity-50">
                <span>{{ label(link.label) }}</span>
            </span>
        </template>
    </nav>
</template>
