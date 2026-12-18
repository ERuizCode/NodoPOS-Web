<script setup lang="ts">
import { SidebarTrigger } from '@/components/ui/sidebar';
</script>

<template>
    <!-- Phones only: the menu button. Titles live in each page and the language in Settings. -->
    <header class="flex h-10 shrink-0 items-center px-3 md:hidden">
        <SidebarTrigger />
    </header>
</template>
