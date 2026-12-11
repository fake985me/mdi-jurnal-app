<template>
  <section v-if="stocks.length" class="rounded-lg border border-indigo-100 bg-white p-4 space-y-3">
    <h3 class="font-semibold">{{ t('installation.projectMaterialStockTitle') }}</h3>
    <p class="text-xs text-gray-500">{{ t('installation.catalogueStockHelp') }}</p>
    <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-gray-50"><tr><th class="p-3 text-left">{{ t('installation.item') }}</th><th class="p-3 text-left">SKU</th><th class="p-3 text-left">{{ t('installation.returnWarehouse') }}</th><th class="p-3 text-right">{{ t('installation.catalogueStockQuantity') }}</th><th class="p-3 text-right">{{ t('installation.materialRemainder') }}</th><th class="p-3 text-left">{{ t('installation.unit') }}</th></tr></thead><tbody><tr v-for="stock in stocks" :key="stock.id" class="border-t"><td class="p-3">{{ stock.name }}</td><td class="p-3 font-mono">{{ stock.product?.sku || '—' }}</td><td class="p-3">{{ stock.warehouse?.name || warehouseName }}</td><td class="p-3 text-right font-semibold">{{ Number(stock.catalogue_quantity || 0).toLocaleString(uiLocale()) }}</td><td class="p-3 text-right">{{ Number(stock.quantity).toLocaleString(uiLocale(), { maximumFractionDigits: 3 }) }}</td><td class="p-3">{{ stock.unit }}</td></tr></tbody></table></div>
  </section>
</template>
<script setup>
import { useI18n } from 'vue-i18n';
import { uiLocale } from '../utils/uiText';
defineProps({ stocks: { type: Array, default: () => [] }, warehouseName: { type: String, default: '' } });
const { t } = useI18n();
</script>
