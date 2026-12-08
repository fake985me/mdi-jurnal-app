<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-2xl font-bold text-gray-900">{{ $t('ui.transactionDetails') }}</h2>
        <p v-if="transaction" class="mt-1 text-sm text-gray-500">{{ transaction.payable_reference || transaction.reference_number || '-' }}</p>
      </div>
      <router-link :to="{ name: 'AccountingTransactions', query: route.query }" class="btn-secondary">{{ $t('transactionDetail.back') }}</router-link>
    </div>

    <p v-if="loading" role="status" class="card p-8 text-center text-gray-500">{{ $t('ui.loadingTransactions') }}</p>
    <div v-else-if="error" role="alert" class="card p-6 space-y-4">
      <p class="text-red-700">{{ error }}</p>
      <button type="button" class="btn-secondary" @click="loadTransaction">{{ $t('purchasePage.retry') }}</button>
    </div>
    <template v-else-if="transaction">
      <div class="card">
        <div class="card-header flex flex-wrap items-center justify-between gap-3">
          <h3 class="text-lg font-semibold">{{ $t('transactionDetail.paymentInfo') }}</h3>
          <span :class="statusBadge(transaction.status)">{{ $label(transaction.status) }}</span>
        </div>
        <dl class="grid gap-x-10 gap-y-5 p-6 sm:grid-cols-2 lg:grid-cols-3 text-sm">
          <div v-for="field in fields" :key="field.label" class="min-w-0">
            <dt class="text-gray-500">{{ $t(field.label) }}</dt>
            <dd class="mt-1 font-medium text-gray-900 whitespace-pre-wrap break-words">{{ field.value || '-' }}</dd>
          </div>
        </dl>
        <div class="border-t border-gray-100 p-6 text-sm">
          <p class="text-gray-500">{{ $t('projectInvestment.progress.notes') }}</p>
          <p class="mt-1 whitespace-pre-wrap break-words">{{ transaction.notes || '-' }}</p>
        </div>
      </div>

      <ProjectFinancialHistory v-if="transaction.project_investment_id" :project-id="transaction.project_investment_id" />
      <div v-if="hasItems" class="table-wrapper">
        <div class="card-header"><h3 class="text-lg font-semibold">{{ $t(isPurchase ? 'ui.purchaseItems' : 'transactionDetail.items') }}</h3></div>
        <div class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead class="table-header">
              <tr>
                <th class="px-6 py-3 text-left">{{ $t('sales.product') }}</th>
                <th class="px-6 py-3 text-right">{{ $t('sales.quantity') }}</th>
                <th class="px-6 py-3 text-right">{{ $t('ui.price') }}</th>
                <th class="px-6 py-3 text-right">{{ $t('sales.subtotal') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
              <tr v-for="item in transaction.payable?.items || []" :key="item.id">
                <td class="px-6 py-4">
                  <p class="font-medium text-gray-900">{{ item.product?.title || item.product?.name || item.description || '-' }}</p>
                  <p v-if="item.product?.sku" class="mt-1 text-xs text-gray-500">SKU: {{ item.product.sku }}</p>
                  <p v-if="!item.product_id" class="mt-1 text-xs text-gray-500">{{ $t('transactionDetail.manualItem') }}</p>
                </td>
                <td class="px-6 py-4 text-right whitespace-nowrap">{{ item.quantity }} {{ item.unit || '' }}</td>
                <td class="px-6 py-4 text-right whitespace-nowrap">{{ currency(item.unit_price) }}</td>
                <td class="px-6 py-4 text-right font-medium whitespace-nowrap">{{ currency(item.subtotal) }}</td>
              </tr>
              <tr v-if="!transaction.payable?.items?.length"><td colspan="4" class="p-8 text-center text-gray-500">{{ $t('common.noData') }}</td></tr>
            </tbody>
          </table>
        </div>
        <div class="border-t border-gray-200 px-6 py-4 text-right">
          <p class="font-semibold">{{ $t('transactionDetail.documentTotal') }}: {{ currency(transaction.payable?.total_amount) }}</p>
          <p class="mt-2 font-semibold">{{ $t('ui.invoiceTotal') }}: {{ transaction.invoice_total != null ? currency(transaction.invoice_total) : '—' }}</p>
          <p class="mt-1 text-xs text-gray-500">{{ $t('transactionDetail.totalHelp') }}</p>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import { displayLabel } from '../../utils/displayLabel';
import { displayDate, uiLocale } from '../../utils/uiText';
import ProjectFinancialHistory from '../../components/ProjectFinancialHistory.vue';

const route = useRoute();
const { t } = useI18n();
const transaction = ref(null);
const loading = ref(true);
const error = ref('');
const isPurchase = computed(() => transaction.value?.payable_type_label === 'purchase');
const hasItems = computed(() => ['purchase', 'sale'].includes(transaction.value?.payable_type_label));
const currency = value => new Intl.NumberFormat(uiLocale(), { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
const statusBadge = status => ({ paid: 'badge-success', unpaid: 'badge-warning', cancelled: 'badge-danger' }[status] || 'badge');
const typeKeys = { purchase: 'labels.purchase', sale: 'labels.sale', expense: 'expenses.title', project_contract: 'ui.projectContract', msa_contract: 'ui.msaContract' };
const fields = computed(() => {
  const payment = transaction.value;
  if (!payment) return [];
  return [
    { label: 'ui.document', value: payment.payable_reference },
    { label: 'ui.transactionType2', value: typeKeys[payment.payable_type_label] ? t(typeKeys[payment.payable_type_label]) : payment.payable_type_label },
    { label: 'ui.customerSupplierProject', value: payment.payable_party },
    { label: 'ui.paymentReference', value: payment.reference_number },
    { label: 'ui.paymentDate', value: displayDate(payment.payment_date, { day: 'numeric', month: 'short', year: 'numeric' }) },
    { label: 'ui.payType', value: displayLabel(payment.payment_type) },
    { label: 'ui.amount', value: currency(payment.amount) },
    { label: 'sales.tax', value: currency(payment.tax_amount) + (payment.tax_type ? ` (${payment.tax_type.toUpperCase()} ${payment.tax_rate}%)` : '') },
    { label: 'ui.invoiceTotal', value: payment.invoice_total != null ? currency(payment.invoice_total) : '—' },
    { label: 'ui.method', value: payment.method },
    { label: 'ui.bankAccount', value: [payment.bank_account?.bank_name, payment.bank_account?.account_number].filter(Boolean).join(' ') },
    { label: 'ui.recordedBy', value: payment.user?.name },
  ];
});

let latestRequest = 0;
const loadTransaction = async () => {
  const request = ++latestRequest;
  loading.value = true;
  error.value = '';
  transaction.value = null;
  try {
    const response = await api.get(`/payments/${encodeURIComponent(route.params.id)}`);
    if (request === latestRequest) transaction.value = response.data;
  } catch (err) {
    if (request === latestRequest) error.value = t(err.response?.status === 404 ? 'transactionDetail.notFound' : 'transactionDetail.loadError');
  } finally {
    if (request === latestRequest) loading.value = false;
  }
};
watch(() => route.params.id, loadTransaction, { immediate: true });
onBeforeUnmount(() => { latestRequest++; });
</script>
