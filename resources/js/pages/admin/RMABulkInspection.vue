<template>
  <div class="space-y-5">
    <router-link :to="{ name: 'RMAs' }" class="text-indigo-600">{{ $t('ui.kembaliKeRmaManagement') }}</router-link>
    <h2 class="text-2xl font-bold">{{ $t('bulkInspection.title') }}</h2>
    <p v-if="loading" role="status">{{ $t('ui.loadingRmaData') }}</p>
    <div v-else-if="saved" class="card space-y-4 p-6" role="status">
      <p>{{ $t('bulkInspection.saved', { count: savedCount }) }}</p>
      <router-link :to="{ name: 'Deliveries' }" class="btn-primary inline-block">{{ $t('ui.bukaDelivery') }}</router-link>
    </div>
    <form v-else-if="rows.length" @submit.prevent="save" class="space-y-4">
      <p class="rounded-lg bg-blue-50 p-4 text-sm text-blue-800">{{ $t('bulkInspection.help') }}</p>
      <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="w-full min-w-[980px] text-left text-sm">
          <thead class="bg-gray-50"><tr>
            <th class="p-4">{{ $t('ui.rmaCode') }} / {{ $t('sales.product') }}</th>
            <th class="p-4">{{ $t('ui.inspectionResults') }}</th>
            <th class="p-4">{{ $t('ui.inspectionNotes') }}</th>
            <th class="p-4">{{ $t('sales.actions') }}</th>
          </tr></thead>
          <tbody v-for="(row, index) in rows" :key="row.rma.id" class="border-t" :data-rma-id="row.rma.id">
            <tr>
              <td class="p-4 align-top">
                <p class="font-semibold">{{ row.rma.rma_code }}</p>
                <p>{{ row.rma.product?.title }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ row.rma.customer_name }} · {{ row.rma.sale?.invoice_number }}</p>
                <p class="mt-2 break-all font-mono text-xs">S/N: {{ row.rma.serial_number || '—' }}</p>
                <p class="mt-1">{{ $t('sales.quantity') }}: {{ row.rma.quantity }}</p>
                <details v-if="row.rma.notes" class="mt-2 text-xs text-gray-600">
                  <summary class="cursor-pointer">{{ $t('claimForm.reason') }} / {{ $t('claimForm.notes') }}</summary>
                  <p class="mt-2 whitespace-pre-wrap break-words">{{ row.rma.notes }}</p>
                </details>
                <p v-if="!isInspectable(row.rma)" class="mt-2 text-red-700">{{ $t('bulkInspection.unavailable') }}</p>
              </td>
              <td class="p-4 align-top min-w-56"><label class="sr-only" :for="`result-${row.rma.id}`">{{ $t('ui.inspectionResults') }}</label>
                <select :id="`result-${row.rma.id}`" v-model="row.result" :disabled="saving || !isInspectable(row.rma)" class="input" required>
                  <option value="">{{ $t('bulkInspection.chooseResult') }}</option>
                  <option value="normal">{{ $t('ui.itemRestoredReturnShipment') }}</option>
                  <option value="replace">{{ $t('ui.itemReplacementRequired') }}</option>
                </select>
              </td>
              <td class="p-4 align-top min-w-64"><label class="sr-only" :for="`notes-${row.rma.id}`">{{ $t('ui.inspectionNotes') }}</label>
                <textarea :id="`notes-${row.rma.id}`" v-model="row.condition" :disabled="saving || !isInspectable(row.rma)" required maxlength="5000" rows="4" class="input"></textarea>
              </td>
              <td class="p-4 align-top"><button type="button" :disabled="saving" @click="removeRow(index)" class="text-red-600 disabled:opacity-50">{{ $t('bulkInspection.remove') }}</button></td>
            </tr>
            <tr v-if="rowErrors(index).length"><td colspan="4" class="px-4 pb-4 text-red-700" role="alert"><p v-for="message in rowErrors(index)" :key="message">{{ message }}</p></td></tr>
          </tbody>
        </table>
      </div>
      <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
      <button type="submit" :disabled="saving || !canSave" class="btn-primary disabled:opacity-50">{{ saving ? $t('sales.saving') : $t('bulkInspection.save', { count: rows.length }) }}</button>
    </form>
    <p v-else role="alert" class="text-red-700">{{ error || $t('bulkInspection.empty') }}</p>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import { useAuthStore } from '../../stores/auth';

const route = useRoute();
const { t } = useI18n();
const auth = useAuthStore();
const rows = ref([]), loading = ref(true), saving = ref(false), saved = ref(false), savedCount = ref(0);
const error = ref(''), errors = ref({});
const isInspectable = rma => ['pending', 'approved', 'received'].includes(rma.status);
const rowErrors = index => Object.entries(errors.value).filter(([key]) => key === `items.${index}` || key.startsWith(`items.${index}.`)).flatMap(([, messages]) => messages);
const removeRow = index => { rows.value.splice(index, 1); errors.value = {}; error.value = ''; };
const canSave = computed(() => rows.value.length > 0 && rows.value.every(row => isInspectable(row.rma)) && ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
onMounted(async () => {
  try {
    const ids = String(route.query.ids || '').split(',');
    if (!ids.length || ids.length > 50 || ids.some(id => !/^[1-9]\d*$/.test(id)) || new Set(ids).size !== ids.length) throw new Error(t('bulkInspection.invalidSelection'));
    const response = await api.get('/rmas/batch-inspection', { params: { ids } });
    rows.value = response.data.rmas.map(rma => ({ rma, result: '', condition: '' }));
  } catch (err) { error.value = err.response?.data?.message || err.message || t('bulkInspection.loadFailed'); }
  finally { loading.value = false; }
});
const save = async () => {
  if (saving.value || !canSave.value) return;
  errors.value = {}; error.value = '';
  rows.value.forEach((row, index) => {
    const messages = [];
    if (!row.condition.trim()) messages.push(t('bulkInspection.notesRequired'));
    if (!['normal', 'replace'].includes(row.result)) messages.push(t('bulkInspection.chooseResult'));
    if (messages.length) errors.value[`items.${index}`] = [...new Set(messages)];
  });
  if (Object.keys(errors.value).length) { error.value = t('bulkInspection.correctErrors'); return; }
  saving.value = true;
  try {
    const response = await api.post('/rmas/batch-inspection', { items: rows.value.map(row => ({ id: row.rma.id,
      result: row.result, condition: row.condition.trim() })) });
    savedCount.value = response.data.processed_count;
    saved.value = true;
  } catch (err) {
    errors.value = err.response?.data?.errors || {};
    error.value = t('bulkInspection.failed') + ' ' + (Object.keys(errors.value).length ? t('bulkInspection.correctErrors') : (err.response?.data?.message || ''));
  } finally { saving.value = false; }
};
</script>
