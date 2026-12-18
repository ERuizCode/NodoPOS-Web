<script setup lang="ts">
import { ImageOff } from '@lucide/vue';

defineProps<{
    src: string | null;
    alt: string;
}>();
</script>

<template>
    <img
        v-if="src"
        :src="src"
        :alt="alt"
        loading="lazy"
        class="size-full object-cover"
    />
    <div
        v-else
        class="flex size-full items-center justify-center bg-muted text-muted-foreground"
        aria-hidden="true"
    >
        <ImageOff class="size-5" />
    </div>
</template>
