<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';

const open = ref(false);
</script>

<template>
    <!-- Phones: filters fold behind a button. From sm up both wrappers use
         display: contents, so the filters sit in the parent grid as before. -->
    <div class="grid gap-2 sm:contents">
        <Button
            type="button"
            variant="outline"
            class="justify-self-start sm:hidden"
            :aria-expanded="open"
            @click="open = !open"
        >
            {{ $t('common.filters') }}
        </Button>
        <div :class="open ? 'grid gap-2 sm:contents' : 'hidden sm:contents'">
            <slot />
        </div>
    </div>
</template>
