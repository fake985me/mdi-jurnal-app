<template>
  <div class="mx-auto max-w-3xl space-y-5 pb-8">
    <router-link :to="{ name: 'WarrantiesCopy' }" class="text-sm text-indigo-600">{{ $t('ui.kembaliKeWarrantyStatus') }}</router-link>
    <h2 class="text-2xl font-bold">{{ $t('labels.warranty_claim') }}</h2>
    <p v-if="loading" role="status">{{ $t('ui.loadingWarrantyData') }}</p>
    <form v-else-if="warranty" @submit.prevent="save" class="card space-y-8 p-5 sm:p-8">
      <section>
        <p class="mb-4 text-xs text-slate-500">{{ $t('claimForm.automatic') }}</p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div v-for="field in summaryFields" :key="field.id">
            <label :for="field.id" class="mb-1 block text-sm font-medium text-slate-600">{{ field.label }}</label>
            <input :id="field.id" :value="field.value || '—'" readonly class="input bg-slate-50 text-slate-600" />
          </div>
        </div>
      </section>
      <fieldset class="space-y-3">
        <legend class="mb-2 text-base font-semibold">{{ $t('claimForm.reason') }} <span class="text-red-500">*</span></legend>
        <p id="reason-help" class="pb-1 text-sm text-slate-500">{{ $t('claimForm.reasonHelp') }}</p>
        <div v-for="reason in reasons" :key="reason.value" class="space-y-2">
          <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg border p-4 shadow-sm transition-colors"
            :class="form.claim_reasons.includes(reason.value) ? 'border-indigo-400 bg-indigo-50' : 'border-slate-200 bg-slate-50 hover:bg-slate-100'">
            <span class="text-sm font-medium">{{ $t(`claimForm.${reason.value}`) }}</span>
            <input v-model="form.claim_reasons" :value="reason.value" type="checkbox" name="claim_reasons" aria-describedby="reason-help" class="h-4 w-4 accent-indigo-600" />
          </label>
          <div v-if="reason.detail && form.claim_reasons.includes(reason.value)" class="px-1 pb-2">
            <label :for="reason.detail" class="mb-1 block text-sm text-slate-500">{{ $t(`claimForm.${reason.detail}`) }} <span class="text-red-500">*</span></label>
            <input :id="reason.detail" v-model="form[reason.detail]" required maxlength="1000" class="input" />
          </div>
        </div>
      </fieldset>
      <section class="space-y-3 border-t border-slate-100 pt-6">
        <label for="claim-evidence" class="block text-base font-semibold">{{ $t('claimForm.evidence') }} <span class="text-red-500">*</span></label>
        <p id="evidence-help" class="text-sm leading-relaxed text-slate-500">{{ $t('claimForm.evidenceHelp') }}</p>
        <p class="text-xs text-slate-400">{{ $t('claimForm.fileLimits') }}</p>
        <div class="relative flex min-h-32 items-center justify-center rounded-lg border-2 border-dashed border-slate-200 bg-slate-50 p-5 focus-within:border-indigo-500 hover:border-indigo-300">
          <span class="text-sm font-medium text-indigo-600">{{ $t('claimForm.chooseFiles') }}</span>
          <input id="claim-evidence" ref="evidenceInput" type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm,.jpg,.jpeg,.png,.webp,.mp4,.mov,.webm"
            aria-describedby="evidence-help" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" @change="selectFiles" />
        </div>
        <ul v-if="evidence.length" class="space-y-2">
          <li v-for="(file, index) in evidence" :key="`${file.name}-${index}`" class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
            <span class="min-w-0 break-all">{{ file.name }} <span class="text-xs text-slate-400">({{ (file.size / 1024 / 1024).toFixed(2) }} MB)</span></span>
            <button type="button" class="shrink-0 text-red-600" :aria-label="`${$t('claimForm.remove')} ${file.name}`" @click="evidence.splice(index, 1)">{{ $t('claimForm.remove') }}</button>
          </li>
        </ul>
      </section>
      <section class="space-y-2 border-t border-slate-100 pt-6">
        <label for="claim-notes" class="block text-base font-semibold">{{ $t('claimForm.notes') }}</label>
        <p id="notes-help" class="text-sm text-slate-500">{{ $t('claimForm.notesHelp') }}</p>
        <textarea id="claim-notes" v-model="form.notes" maxlength="5000" rows="4" aria-describedby="notes-help" class="input"></textarea>
      </section>
      <p class="text-sm text-slate-500">{{ $t('ui.setelahDisimpanKlaimMasukKeRmaManagementUntukPengecekanBarang') }}</p>
      <p v-if="error" role="alert" class="text-sm text-red-700">{{ $ui(error) }}</p>
      <button :disabled="saving" class="btn-primary w-full sm:w-auto">{{ saving ? $t('sales.saving') : $t('ui.saveClaim') }}</button>
    </form>
    <p v-else-if="error" role="alert" class="text-red-700">{{ $ui(error) }}</p>
  </div>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { uiText, displayDate } from '../../utils/uiText';
import api from '../../services/api';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const warranty = ref(null);
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const evidence = ref([]);
const evidenceInput = ref(null);
const reasons = [
  { value: 'hardware', detail: 'hardware_details' },
  { value: 'software' },
  { value: 'overheating' },
  { value: 'power' },
  { value: 'other', detail: 'other_details' },
];
const form = ref({ claim_reasons: [], hardware_details: '', other_details: '', notes: '' });
const summaryFields = computed(() => [
  { id: 'claim-customer', label: t('claimForm.customer'), value: warranty.value?.sale?.customer_name },
  { id: 'claim-product', label: t('claimForm.product'), value: warranty.value?.product?.title },
  { id: 'claim-invoice', label: t('claimForm.invoice'), value: warranty.value?.sale?.invoice_number },
  { id: 'claim-serial', label: t('claimForm.serial'), value: warranty.value?.serial_number },
  { id: 'claim-tracking', label: t('claimForm.tracking'), value: warranty.value?.tracking_number },
  { id: 'claim-expiry', label: t('claimForm.expiry'), value: displayDate(warranty.value?.coverage_end_date) },
]);

function selectFiles(event) {
  const files = [...evidence.value, ...Array.from(event.target.files || [])];
  event.target.value = '';
  if (files.length > 5 || files.some(file => file.size > 20 * 1024 * 1024 || !/\.(jpe?g|png|webp|mp4|mov|webm)$/i.test(file.name))) {
    error.value = t('claimForm.invalidFiles');
    return;
  }
  evidence.value = files;
  error.value = '';
}

onMounted(async () => {
  try {
    warranty.value = (await api.get(`/warranties/${route.params.id}`)).data;
  } catch (err) { error.value = err.response?.data?.message || uiText('Gagal memuat garansi.'); }
  finally { loading.value = false; }
});

async function save() {
  if (saving.value) return;
  error.value = '';
  if (!form.value.claim_reasons.length) {
    error.value = t('claimForm.reasonRequired');
    return;
  }
  if (!evidence.value.length) {
    error.value = t('claimForm.evidenceRequired');
    evidenceInput.value?.focus();
    return;
  }
  const now = new Date();
  const payload = new FormData();
  payload.append('issue_date', `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`);
  payload.append('notes', form.value.notes);
  for (const reason of form.value.claim_reasons) payload.append('claim_reasons[]', reason);
  for (const reason of reasons) {
    if (reason.detail && form.value.claim_reasons.includes(reason.value)) payload.append(reason.detail, form.value[reason.detail]);
  }
  for (const file of evidence.value) payload.append('evidence[]', file);
  saving.value = true;
  try {
    await api.post(`/warranties/${route.params.id}/claim`, payload, { headers: { 'Content-Type': 'multipart/form-data' } });
    await router.push({ name: 'RMAs' });
  } catch (err) { error.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText('Gagal menyimpan klaim.'); }
  finally { saving.value = false; }
}
</script>
