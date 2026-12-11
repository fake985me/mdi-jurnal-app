<template>
  <div>
    <slot :items="visibleItems" />
    <div v-if="items.length > pageSize" class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-2 text-xs text-slate-500">
      <span class="whitespace-nowrap" aria-live="polite">{{ start + 1 }}–{{ Math.min(start + pageSize, items.length) }} / {{ items.length }}</span>
      <div class="flex items-center gap-1">
        <button type="button" @click="page = currentPage - 1" :disabled="currentPage === 1" :aria-label="$t('sales.previous')" class="rounded border border-slate-200 px-2 py-1 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed">‹</button>
        <span class="px-1 tabular-nums">{{ currentPage }} / {{ pageCount }}</span>
        <button type="button" @click="page = currentPage + 1" :disabled="currentPage === pageCount" :aria-label="$t('sales.next')" class="rounded border border-slate-200 px-2 py-1 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed">›</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({ items: { type: Array, default: () => [] } });
const pageSize = 5;
const page = ref(1);
const pageCount = computed(() => Math.max(1, Math.ceil(props.items.length / pageSize)));
const currentPage = computed(() => Math.min(Math.max(1, page.value), pageCount.value));
const start = computed(() => (currentPage.value - 1) * pageSize);
const visibleItems = computed(() => props.items.slice(start.value, start.value + pageSize));
watch(() => props.items, () => { page.value = 1; });
</script>
