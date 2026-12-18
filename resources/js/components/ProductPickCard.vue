<script setup lang="ts">
import ProductImage from '@/components/ProductImage.vue';

defineProps<{
    name: string;
    imageUrl: string | null;
}>();
</script>

<template>
    <button
        type="button"
        class="flex flex-col overflow-hidden rounded-md border text-left transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
    >
        <div class="aspect-[4/3] w-full">
            <ProductImage :src="imageUrl" :alt="name" />
        </div>
        <div class="min-w-0 space-y-0.5 p-1.5 text-xs">
            <div class="line-clamp-2 font-medium">
                {{ name }}
            </div>
            <slot />
        </div>
    </button>
</template>
