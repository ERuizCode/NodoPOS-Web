<script setup lang="ts">
import { computed } from 'vue';

export type BarPoint = { label: string; value: number; display: string };

const props = defineProps<{ points: BarPoint[]; title: string }>();

const max = computed(() => Math.max(0, ...props.points.map((p) => p.value)));

// Zero values keep a 2px stub so the day is still visible; all-zero charts stay flat.
const height = (value: number) =>
    max.value > 0 ? `${Math.max((value / max.value) * 100, 2)}%` : '2%';
</script>

<template>
    <div class="w-full min-w-0 px-3">
        <div
            role="list"
            :aria-label="title"
            class="flex h-48 items-end gap-px sm:gap-0.5"
        >
            <div
                v-for="(point, index) in points"
                :key="index"
                role="listitem"
                class="flex h-full min-w-0 flex-1 items-end"
                :title="`${point.label}: ${point.display}`"
                :aria-label="`${point.label}: ${point.display}`"
            >
                <div
                    class="w-full rounded-t-sm"
                    :class="point.value > 0 ? 'bg-primary' : 'bg-muted'"
                    :style="{ height: height(point.value) }"
                />
            </div>
        </div>
        <div class="mt-1 flex gap-px sm:gap-0.5" aria-hidden="true">
            <div
                v-for="(point, index) in points"
                :key="index"
                class="relative h-4 min-w-0 flex-1"
            >
                <span
                    class="absolute top-0 left-1/2 -translate-x-1/2 text-[10px] whitespace-nowrap text-muted-foreground"
                    :class="[
                        (points.length - 1 - index) % 5 === 0 ? '' : 'hidden',
                        (points.length - 1 - index) % 2 === 0
                            ? 'md:block'
                            : 'md:hidden',
                    ]"
                    >{{ point.label }}</span
                >
            </div>
        </div>
    </div>
</template>
