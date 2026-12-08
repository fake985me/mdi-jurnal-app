<template>
  <section id="financial-history" class="card space-y-4 p-5" data-testid="project-financial-history">
    <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-semibold">{{ t('projectFinance.title') }}</h3><p class="mt-1 text-sm text-gray-500">{{ data?.invoice_number || data?.project_code }} · {{ t('projectFinance.help') }}</p></div><button type="button" @click="load" :disabled="loading" class="btn-secondary">{{ t('ui.update') }}</button></div>
    <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
    <p v-if="data?.invoice_total != null" class="text-sm font-medium">{{ t('ui.invoiceTotal') }}: {{ currency(data.invoice_total) }}</p>
    <p v-if="loading" role="status" class="text-sm text-gray-500">{{ t('common.loading') }}</p>
    <template v-if="data">
      <div class="grid gap-3 sm:grid-cols-4"><div v-for="key in ['received','spent','pending','net']" :key="key" class="rounded-lg bg-slate-50 p-3"><p class="text-xs text-gray-500">{{ t(`projectFinance.${key}`) }}</p><p class="mt-1 font-semibold">{{ currency(data.summary[key]) }}</p></div></div>
      <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-3 text-left">{{ t('sales.date') }}</th><th class="p-3 text-left">{{ t('ui.type') }}</th><th class="p-3 text-left">{{ t('ui.documentReference') }}</th><th class="p-3 text-left">{{ t('expenses.vendor') }}</th><th class="p-3 text-left">{{ t('expenses.item') }}</th><th class="p-3 text-left">{{ t('expenses.status') }}</th><th class="p-3 text-right">{{ t('projectFinance.amount') }}</th><th class="p-3 text-left">{{ t('ui.methodBank') }}</th></tr></thead><tbody class="divide-y">
        <tr v-for="row in data.rows" :key="row.key"><td class="p-3 whitespace-nowrap">{{ displayDate(row.date) }}</td><td class="p-3 whitespace-nowrap">{{ t(`projectFinance.${row.type}`) }}<p class="text-xs text-gray-500">{{ row.payment_type ? displayLabel(row.payment_type) : '' }}</p></td><td class="p-3"><router-link v-if="row.payment_id" :to="{ name: 'AccountingTransactionDetail', params: { id: row.payment_id } }" class="text-indigo-600 underline">{{ row.document_number }}</router-link><router-link v-else :to="{ name: 'Purchases', query: { type: 'request', purchase: row.document_id } }" class="text-indigo-600 underline">{{ row.document_number }}</router-link><p class="text-xs text-gray-500">{{ row.reference }}</p><p class="text-xs text-gray-500">{{ row.recorded_by }}</p></td><td class="p-3">{{ row.party || '—' }}</td><td class="p-3 min-w-48"><p v-for="(item,index) in row.items" :key="index">{{ item.name }} · {{ Number(item.quantity).toLocaleString(uiLocale()) }} {{ item.unit }}<span v-if="item.total != null"> ? {{ currency(item.total) }}</span></p><p v-if="row.notes" class="mt-1 max-w-sm whitespace-pre-wrap text-xs text-gray-500">{{ row.notes }}</p></td><td class="p-3 whitespace-nowrap">{{ row.status === 'requested' ? t('projectFinance.requested') : displayLabel(row.status) }}</td><td class="p-3 text-right whitespace-nowrap font-medium" :class="row.direction === 'in' ? 'text-green-700' : 'text-amber-800'">{{ row.direction === 'in' ? '+' : '−' }} {{ currency(row.amount) }}<p v-if="row.tax_amount" class="text-xs font-normal text-gray-500">{{ t('sales.tax') }}: {{ currency(row.tax_amount) }}</p></td><td class="p-3">{{ row.method || '—' }}<p class="text-xs text-gray-500">{{ row.bank }}</p></td></tr>
        <tr v-if="!data.rows.length"><td colspan="8" class="p-6 text-center text-gray-500">{{ t('common.noData') }}</td></tr>
      </tbody></table></div>
    </template>
  </section>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../services/api';
import { displayDate, uiLocale } from '../utils/uiText';
import { displayLabel } from '../utils/displayLabel';
const props = defineProps({ projectId: { type: [Number, String], required: true } });
const { t } = useI18n();
const data = ref(null), loading = ref(false), error = ref('');
let requestId = 0;
const currency = value => new Intl.NumberFormat(uiLocale(), { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value || 0));
async function load() {
  const id = ++requestId; loading.value = true; error.value = '';
  try { const response = await api.get(`/project-investments/${props.projectId}/financial-history`); if (id === requestId) data.value = response.data; }
  catch (err) { if (id === requestId) error.value = err.response?.data?.message || t('projectFinance.loadError'); }
  finally { if (id === requestId) loading.value = false; }
}
watch(() => props.projectId, () => { data.value = null; load(); }, { immediate: true });
onBeforeUnmount(() => { requestId++; });
</script>
