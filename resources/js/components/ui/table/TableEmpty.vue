<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  colspan?: number
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <tr data-slot="table-empty" class="hover:bg-transparent">
    <td
      :colspan="colspan"
      :class="cn('text-muted-foreground h-24 p-2 text-center align-middle', props.class)"
    >
      <slot />
    </td>
  </tr>
</template>
