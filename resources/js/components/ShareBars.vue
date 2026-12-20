<script setup lang="ts">
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Row = {
    label: string;
    value: number;
    display: string;
    detail?: string;
};

const props = defineProps<{
    rows: Row[];
    title: string;
    empty: string;
}>();

const max = computed(() => Math.max(0, ...props.rows.map((row) => row.value)));

// Zero values keep a 2px stub so the row is still visible; all-zero lists stay flat.
const width = (value: number) =>
    max.value > 0 ? `${Math.max((value / max.value) * 100, 2)}%` : '2%';
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>{{ title }}</CardTitle>
        </CardHeader>
        <CardContent>
            <p v-if="rows.length === 0" class="text-sm text-muted-foreground">
                {{ empty }}
            </p>
            <ol v-else class="divide-y">
                <li
                    v-for="(row, index) in rows"
                    :key="index"
                    class="space-y-1 py-2 text-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="min-w-0 font-medium break-words">{{
                            row.label
                        }}</span>
                        <span class="shrink-0 font-semibold">{{
                            row.display
                        }}</span>
                    </div>
                    <div
                        class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full rounded-full bg-primary"
                            :style="{ width: width(row.value) }"
                        />
                    </div>
                    <p v-if="row.detail" class="text-xs text-muted-foreground">
                        {{ row.detail }}
                    </p>
                </li>
            </ol>
        </CardContent>
    </Card>
</template>
