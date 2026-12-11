<template>
  <div class="space-y-5">
    <header class="flex flex-wrap justify-between gap-3">
      <div><h2 class="text-2xl font-bold">{{ t('deliveryGroup.title') }}</h2><p v-if="group" class="mt-1 text-sm text-gray-500">{{ group.number }}</p></div>
      <router-link :to="{name: 'Deliveries'}" class="btn-secondary">{{ t('deliveryGroup.back') }}</router-link>
    </header>
    <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-4 text-red-700">{{ error }}</p>
    <p v-if="loading" role="status" class="card p-8">{{ t('common.loading') }}</p>
    <template v-else-if="group">
      <div class="card p-5 space-y-4">
        <div class="flex flex-wrap justify-between items-center gap-3"><div><strong>{{ group.recipient }}</strong><p class="text-sm whitespace-pre-wrap">{{ group.destination }}</p><p class="text-sm text-gray-500">{{ group.contact }} · {{ group.courier || '-' }} · {{ group.tracking_number || '-' }}</p></div><span class="badge-info">{{ $label(group.status) }}</span></div>
        <p class="text-sm text-gray-500">{{ t('deliveryGroup.detailHelp') }}</p>
        <p v-if="group.dissolved_at" class="text-amber-700">{{ t('deliveryGroup.separated') }}</p>
        <div class="flex flex-wrap gap-3"><button v-if="!group.dissolved_at" @click="printNote" :disabled="printing" class="btn-primary">{{ t('deliveryNote.print') }}</button><button v-if="canManage && group.status === 'preparing' && !group.dissolved_at" @click="separate" :disabled="saving" class="btn-secondary">{{ t('deliveryGroup.separate') }}</button></div>
        <ul v-if="group.attachments?.length" class="text-sm"><li v-for="file in group.attachments" :key="file.id"><button @click="download(`shipment-${group.id}`, file)" class="text-indigo-600 underline">{{ file.original_name }}</button></li></ul>
      </div>
      <div class="table-wrapper"><div class="card-header font-semibold">{{ t('deliveryGroup.documents') }}</div><div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-4 text-left">{{ t('ui.transactionDocument') }}</th><th class="p-4 text-left">{{ t('sales.product') }}</th><th class="p-4 text-left">{{ t('projectInvestment.materials.status') }}</th><th class="p-4 text-left">{{ t('sales.actions') }}</th></tr></thead><tbody class="divide-y bg-white"><tr v-for="member in group.members" :key="member.id"><td class="p-4"><p class="font-semibold">{{ member.number }}</p><p class="text-xs text-gray-500">{{ $label(member.type) }}</p><p v-if="member.source_missing" class="text-red-600">{{ t('deliveryGroup.missingSource') }}</p></td><td class="p-4"><p v-for="(item, index) in member.items" :key="index">{{ item.product }} × {{ item.quantity }}</p></td><td class="p-4">{{ $label(member.status) }}</td><td class="p-4 space-y-2"><router-link :to="member.route || '/dashboard/deliveries'" class="block text-indigo-600">{{ t('deliveryGroup.source') }}</router-link><router-link v-if="serialRoute(member)" :to="serialRoute(member)" class="block text-purple-600">{{ t('ui.serialNumber') }}</router-link><button v-for="file in member.attachments || []" :key="file.id" @click="download(member.id, file)" class="block text-indigo-600 underline">{{ file.original_name }}</button></td></tr></tbody></table></div></div>
      <form v-if="canManage && !group.dissolved_at" @submit.prevent="save" class="card p-5 space-y-4" data-testid="group-status">
        <h3 class="font-semibold">{{ t('ui.updateDeliveryStatus') }}</h3>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="text-sm">{{ t('projectInvestment.materials.status') }}<select v-model="form.status" name="status" class="input mt-1"><option v-for="status in group.allowed_statuses || [group.status]" :key="status" :value="status">{{ $label(status) }}</option></select></label>
          <label class="text-sm">{{ t('ui.courierDeliveryPerson') }}<input v-model="form.courier" name="courier" maxlength="100" class="input mt-1" /></label>
          <label class="text-sm">{{ t('deliveries.trackingNumber') }}<input v-model="form.tracking_number" name="tracking_number" maxlength="100" class="input mt-1" /></label>
          <label class="text-sm">{{ t('ui.addressDeliveryDestination') }}<textarea v-model="form.destination" name="destination" required maxlength="2000" class="input mt-1" rows="2"></textarea></label>
        </div>
        <label class="block text-sm">{{ t('projectInvestment.progress.notes') }}<textarea v-model="form.notes" name="notes" maxlength="2000" class="input mt-1" rows="2"></textarea></label>
        <label class="block text-sm">{{ t('ui.attachment') }}<input type="file" multiple accept=".jpg,.jpeg,.png,.webp,.gif,.bmp,.avif,.pdf,.doc,.docx,.xls,.xlsx,.csv" @change="files = Array.from($event.target.files)" class="block mt-2" /></label>
        <p class="text-xs text-gray-500">{{ t('ui.imagesPdfWordOrExcelUpTo5Files10MbPerFile') }}</p>
        <button :disabled="saving" class="btn-primary">{{ t(saving ? 'sales.saving' : 'common.save') }}</button>
      </form>
    </template>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '../../stores/auth';
import api from '../../services/api';
import { printDeliveryNote } from '../../utils/printDeliveryNote';
const route = useRoute(), router = useRouter(), {t} = useI18n(), auth = useAuthStore();
const group = ref(null), loading = ref(true), saving = ref(false), printing = ref(false), error = ref(''), files = ref([]);
const form = ref({});
const canManage = computed(() => ['superadmin','admin','sales','staff'].includes(auth.user?.role));
const message = err => Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || t('deliveryGroup.failed');
let requestId = 0;
const load = async () => {
  const id = ++requestId;
  loading.value = true; error.value = '';
  try { const response = await api.get(`/delivery-groups/${route.params.id}`); if (id === requestId) {group.value = response.data; form.value = Object.fromEntries(['status','courier','tracking_number','destination','notes'].map(key => [key, response.data[key] || '']));} }
  catch (err) { if (id === requestId) error.value = message(err); }
  finally { if (id === requestId) loading.value = false; }
};
const save = async () => {
  if (saving.value) return;
  saving.value = true; error.value = '';
  try {
    if (files.value.length) {
      const payload = new FormData(); payload.append('_method', 'PUT');
      for (const [key, value] of Object.entries(form.value)) payload.append(key, value ?? '');
      files.value.forEach(file => payload.append('attachments[]', file));
      await api.post(`/delivery-groups/${route.params.id}`, payload, {headers: {'Content-Type': 'multipart/form-data'}});
    } else await api.put(`/delivery-groups/${route.params.id}`, form.value);
    files.value = []; await load();
  } catch (err) { error.value = message(err); }
  finally { saving.value = false; }
};
const separate = async () => {
  if (!confirm(t('deliveryGroup.confirmSeparate'))) return;
  saving.value = true; error.value = '';
  try { await api.post(`/delivery-groups/${route.params.id}/dissolve`); await router.push({name: 'Deliveries'}); }
  catch (err) { error.value = message(err); }
  finally { saving.value = false; }
};
const printNote = async () => { printing.value = true; try {await printDeliveryNote(`shipment-${group.value.id}`);} catch(err) {error.value = err.message;} finally {printing.value = false;} };
const serialRoute = member => member.id.startsWith('rmagroup-') ? {name: 'RMAGroupSerialNumbers', params: {id: member.id.slice(9)}}
  : member.delivery_id || /^(installation|transfer|rma|lending)-/.test(member.id) ? {name: 'DeliverySerialNumbers', params: {id: member.delivery_id || member.id}} : null;
const download = async (key, file) => {
  try {const response = await api.get(`/delivery-requests/${key}/attachments/${file.id}`, {responseType: 'blob'}); const url = URL.createObjectURL(response.data); const link = document.createElement('a'); link.href = url; link.download = file.original_name; link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);}
  catch (err) {error.value = message(err);}
};
watch(() => route.params.id, () => {group.value = null; files.value = []; load();}, {immediate: true});
onBeforeUnmount(() => { requestId++; });
</script>
