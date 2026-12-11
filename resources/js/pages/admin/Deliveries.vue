<template>
  <div class="space-y-5">
    <div>
      <h2 class="text-2xl font-bold text-gray-900">{{ $t('sales.delivery') }}</h2>
      <p class="mt-1 text-sm text-gray-500">{{ $t('deliveries.trackingDescription') }}</p>
    </div>

    <div v-if="deliveries.pending_rma_inspections?.total" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
      <p>{{ $t('rmaShipping.awaitingInspection', { count: deliveries.pending_rma_inspections.total }) }}</p>
      <router-link v-if="canInspectRma && deliveries.pending_rma_inspections.ids?.length" :to="{ name: 'RMABulkInspection', query: { ids: deliveries.pending_rma_inspections.ids.join(',') } }" class="mt-3 inline-block font-semibold underline">{{ $t('rmaShipping.inspectPending') }}</router-link>
    </div>

    <div class="card p-4">
      <input
        v-model="filters.search"
        @input="debouncedLoadDeliveries"
        type="search"
        :placeholder="$t('ui.searchTransactionsRecipientsItemsOrTrackingNumbers')"
        class="input max-w-xl"
      />
    </div>

    <div class="table-wrapper">
      <div class="card-header flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">{{ $t('ui.shipmentRecords') }}</h3>
        <div class="flex items-center gap-3"><span class="text-sm text-gray-500">{{ deliveries.total || 0 }} {{ $t('ui.shipments') }}</span><button @click="refresh" :disabled="loading" class="btn-secondary">{{ $t('ui.update') }}</button></div>
      </div>
      <div v-if="canInspectRma" class="space-y-2 border-b border-gray-100 p-4">
        <p class="text-xs text-gray-500">{{ $t('deliveryGroup.selectionHelp') }}</p>
        <div class="flex flex-wrap items-center gap-3">
          <span class="text-sm">{{ $t('deliveryGroup.selected', { count: selectedShipments.length }) }}</span>
          <button type="button" @click="openCombine" :disabled="combining || selectedShipments.length < 2" class="btn-primary disabled:opacity-50">{{ $t(combining ? 'sales.saving' : 'deliveryGroup.combine') }}</button>
          <button v-if="selectedShipments.length" type="button" :disabled="combining" @click="selectedShipments = []" class="btn-secondary">{{ $t('bulkInspection.clear') }}</button>
        </div>
        <p v-if="combineError" role="alert" class="text-sm text-red-700">{{ combineError }}</p>
      </div>
      <p v-if="attachmentDownloadError" class="px-6 py-3 text-sm text-red-700">{{ attachmentDownloadError }}</p>
      <p v-if="deliveryError" role="alert" class="px-6 py-3 text-sm text-red-700">{{ deliveryError }}</p>

      <div v-if="loading" class="p-10 text-center text-sm text-gray-500">{{ $t('ui.loadingDeliveryData') }}</div>
      <div v-else-if="!deliveries.data?.length" class="p-10 text-center text-sm text-gray-500">{{ $t('ui.noDeliveryData') }}</div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full">
          <thead class="table-header">
            <tr>
              <th v-if="canInspectRma" class="px-3 py-3"><input type="checkbox" :checked="allShipmentsSelected" :disabled="combining || !eligibleShipments.length" @change="toggleShipments" :aria-label="$t('deliveryGroup.selectPage')" /></th>
              <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">{{ $t('ui.transactionDocument') }}</th>
              <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">{{ $t('ui.recipientDestination') }}</th>
              <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">{{ $t('sales.delivery') }}</th>
              <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">{{ $t('projectInvestment.materials.status') }}</th>
              <th class="px-6 py-3 text-left text-xs font-medium uppercase text-gray-500">{{ $t('ui.attachment') }}</th>
              <th class="px-6 py-3 text-right text-xs font-medium uppercase text-gray-500">{{ $t('sales.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200 bg-white">
            <tr v-for="delivery in deliveries.data" :key="delivery.id" class="hover:bg-gray-50">
              <td v-if="canInspectRma" class="px-3 py-4"><input type="checkbox" v-model="selectedShipments" :value="delivery.id" :disabled="combining || !canCombine(delivery) || (selectedShipments.length >= 50 && !selectedShipments.includes(delivery.id))" :aria-label="$t('deliveryGroup.select', { code: delivery.number })" /></td>
              <td class="px-6 py-4">
                <p class="text-sm font-semibold text-gray-900">{{ delivery.number || '-' }}</p>
                <p class="text-xs text-gray-500">{{ $label(delivery.type) }}</p>
                <router-link v-for="previous in delivery.previous_groups || []" :key="previous.id" :to="{name: 'DeliveryGroup', params: {id: previous.id}}" class="block text-xs text-indigo-600">{{ $t('deliveryGroup.previous') }}: {{ previous.number }}</router-link>
                <p v-for="(item, index) in delivery.items" :key="index" class="text-xs text-gray-500">{{ item.product || $t('ui.productDeleted') }} &times; {{ item.quantity }} {{ item.unit || '' }}</p>
              </td>
              <td class="px-6 py-4">
                <p class="text-sm font-medium text-gray-900">{{ delivery.party || '-' }}</p>
                <p class="text-xs text-gray-500">{{ delivery.destination || delivery.contact || '-' }}</p>
              </td>
              <td class="px-6 py-4">
                <p class="text-sm text-gray-700">{{ delivery.courier || $t('ui.courierNotSpecified') }}</p>
                <button
                  v-if="delivery.tracking_number"
                  @click="copyTrackingNumber(delivery.tracking_number)"
                  class="mt-1 font-mono text-xs text-indigo-600 hover:text-indigo-800"
                  :title="$t('ui.copyTrackingNumber')"
                >
                  {{ delivery.tracking_number }}
                </button>
              </td>
              <td class="px-6 py-4"><span :class="getDeliveryBadge(delivery.status)">{{ formatStatus(delivery.status) }}</span></td>
              <td class="px-6 py-4 text-sm">
                <ul v-if="delivery.attachments?.length" class="space-y-1">
                  <li v-for="file in delivery.attachments" :key="file.id">
                    <button type="button" @click="downloadAttachment(file, delivery.id)" :title="`Unduh ${file.original_name}`" class="max-w-48 truncate text-left text-indigo-600 hover:underline">{{ file.original_name }}</button>
                  </li>
                </ul>
                <span v-else class="text-gray-400">-</span>
              </td>
              <td class="px-6 py-4 text-right text-sm">
                <button @click="printNote(delivery.id)" :disabled="!!printingNote" class="mr-4 font-medium text-blue-600 hover:text-blue-800 disabled:opacity-50">{{ $t(printingNote === delivery.id ? 'deliveryNote.loading' : 'deliveryNote.print') }}</button>
                <button v-if="canInspectRma" @click="openStatusModal(delivery)" :disabled="!!openingStatus" class="mr-4 font-medium text-indigo-600 hover:text-indigo-800 disabled:opacity-50">{{ $t(openingStatus === delivery.id ? 'common.loading' : 'projectInvestment.materials.status') }}</button>
                <button @click="openSerialPage(delivery)" :disabled="!delivery.id.startsWith('shipment-') && !delivery.id.startsWith('transfer-') && !delivery.id.startsWith('installation-') && !delivery.delivery_id && !delivery.id.startsWith('rma-') && !delivery.id.startsWith('rmagroup-') && !delivery.id.startsWith('lending-')" class="font-medium text-purple-600 hover:text-purple-800 disabled:opacity-50 disabled:cursor-not-allowed">{{ $t(delivery.id.startsWith('shipment-') ? 'deliveryGroup.open' : 'ui.serialNumber') }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="deliveries.data?.length" class="flex items-center justify-between bg-gray-50 px-6 py-4">
        <p class="text-sm text-gray-600">{{ $t('sales.showing') }} {{ deliveries.from }}â€“{{ deliveries.to }} {{ $t('sales.of') }} {{ deliveries.total }}</p>
        <div class="flex gap-2">
          <button @click="loadDeliveries(deliveries.current_page - 1)" :disabled="!deliveries.prev_page_url" class="btn-secondary disabled:opacity-50">{{ $t('sales.previous') }}</button>
          <button @click="loadDeliveries(deliveries.current_page + 1)" :disabled="!deliveries.next_page_url" class="btn-secondary disabled:opacity-50">{{ $t('sales.next') }}</button>
        </div>
      </div>
    </div>

    <div v-if="combineModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <form @submit.prevent="createGroup" class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-xl bg-white p-6 space-y-4" data-testid="combine-shipments">
        <h3 class="text-lg font-bold">{{ $t('deliveryGroup.combine') }}</h3>
        <p class="text-sm text-gray-500">{{ $t('deliveryGroup.selectionHelp') }}</p>
        <p class="text-sm">{{ $t('deliveryGroup.selected', {count: selectedShipments.length}) }}</p>
        <label class="block text-sm">{{ $t('deliveryGroup.recipient') }}<input v-model="groupForm.recipient" name="recipient" required maxlength="255" class="input mt-1" /></label>
        <label class="block text-sm">{{ $t('deliveryGroup.contact') }}<input v-model="groupForm.contact" name="contact" maxlength="255" class="input mt-1" /></label>
        <label class="block text-sm">{{ $t('ui.addressDeliveryDestination') }}<textarea v-model="groupForm.destination" name="destination" required maxlength="2000" class="input mt-1" rows="2"></textarea></label>
        <label class="block text-sm">{{ $t('ui.courierDeliveryPerson') }}<input v-model="groupForm.courier" name="courier" maxlength="100" class="input mt-1" /></label>
        <label class="block text-sm">{{ $t('deliveries.trackingNumber') }}<input v-model="groupForm.tracking_number" name="tracking_number" maxlength="100" class="input mt-1" /></label>
        <label class="block text-sm">{{ $t('projectInvestment.progress.notes') }}<textarea v-model="groupForm.notes" name="notes" maxlength="2000" class="input mt-1" rows="2"></textarea></label>
        <p v-if="combineError" role="alert" class="text-sm text-red-700">{{ combineError }}</p>
        <div class="flex justify-end gap-3"><button type="button" @click="combineModal = false" :disabled="combining" class="btn-secondary">{{ $t('common.cancel') }}</button><button :disabled="combining" class="btn-primary">{{ $t(combining ? 'sales.saving' : 'deliveryGroup.combine') }}</button></div>
      </form>
    </div>

    <div v-if="statusModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div class="w-full max-w-md max-h-[90vh] overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5">
          <h3 class="text-lg font-bold text-gray-900">{{ $t('ui.updateDeliveryStatus') }}</h3>
          <p class="mt-1 text-sm text-gray-500">{{ selectedDelivery?.number || selectedDelivery?.sale?.invoice_number }}</p>
        </div>
        <form @submit.prevent="saveStatus" class="space-y-4">
          <div v-if="selectedDelivery?.id?.startsWith('rma-') || selectedDelivery?.id?.startsWith('rmagroup-')" class="rounded-lg bg-blue-50 p-3 text-sm text-blue-800">
            <p>{{ $t('rmaShipping.requiredBeforeShip') }}</p>
            <button type="button" @click="openSerialPage(selectedDelivery)" class="mt-2 font-semibold underline">{{ $t('rmaShipping.open') }}</button>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">{{ $t('projectInvestment.materials.status') }}</label>
            <select v-model="statusForm.status" required class="input">
              <option v-for="status in statusOptions" :key="status" :value="status">{{ $label(status) }}</option>
            </select>
            <p v-if="selectedDelivery?.status === 'cancelled' && statusOptions.includes('preparing')" class="mt-2 text-xs text-blue-700">{{ $t('deliveryGroup.reopenHelp') }}</p>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">{{ $t('deliveries.trackingNumber') }}</label>
            <input v-model="statusForm.tracking_number" class="input" />
          </div>
          <div><label class="mb-1 block text-sm font-medium">{{ $t('ui.courierDeliveryPerson') }}</label><input v-model="statusForm.courier" class="input" /></div>
          <div><label class="mb-1 block text-sm font-medium">{{ $t('ui.addressDeliveryDestination') }}</label><textarea v-model="statusForm.destination" class="input" rows="2"></textarea></div>
          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">{{ $t('projectInvestment.progress.notes') }}</label>
            <textarea v-model="statusForm.notes" rows="3" class="input"></textarea>
          </div>
          <p v-if="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $ui(error) }}</p>
          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">{{ $t('ui.attachment') }}</label>
            <input type="file" multiple accept=".jpg,.jpeg,.png,.webp,.gif,.bmp,.avif,.pdf,.doc,.docx,.xls,.xlsx,.csv" @change="selectAttachments" :disabled="saving" class="block w-full text-sm text-gray-600" />
            <p class="mt-1 text-xs text-gray-500">{{ $t('ui.imagesPdfWordOrExcelUpTo5Files10MbPerFile') }}</p>
            <ul v-if="selectedDelivery?.attachments?.length" class="mt-2 space-y-1 text-sm">
              <li v-for="file in selectedDelivery.attachments" :key="file.id">
                <button type="button" @click="downloadAttachment(file)" class="text-indigo-600 hover:underline break-all">{{ file.original_name }}</button>
              </li>
            </ul>
            <ul v-if="attachmentFiles.length" class="mt-2 space-y-1 text-sm text-gray-700">
              <li v-for="(file, index) in attachmentFiles" :key="index" class="flex items-center justify-between gap-2">
                <span class="break-all">{{ file.name }}</span>
                <button type="button" @click="attachmentFiles.splice(index, 1)" :disabled="saving" class="text-red-600">{{ $t('common.delete') }}</button>
              </li>
            </ul>
          </div>
          <div class="flex justify-end gap-3 pt-2">
            <button type="button" @click="statusModal = false" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="saving" class="btn-primary">{{ saving ? $t('sales.saving') : $t('common.save') }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText } from '../../utils/uiText';

import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useAuthStore } from '../../stores/auth';
import { useRouter } from 'vue-router';
import api from '../../services/api';
import { printDeliveryNote } from '../../utils/printDeliveryNote';

const printingNote = ref('');
const printNote = async (key) => {
  printingNote.value = key;
  try { await printDeliveryNote(key); }
  catch (error) { alert(error.message); }
  finally { printingNote.value = ''; }
};

const router = useRouter();
const authStore = useAuthStore();
const canInspectRma = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(authStore.user?.role));
const selectedShipments = ref([]), combining = ref(false), combineError = ref('');
const canCombine = delivery => !delivery.id.startsWith('shipment-') && delivery.status === 'preparing';
const eligibleShipments = computed(() => (deliveries.value.data || []).filter(canCombine).map(delivery => delivery.id));
const allShipmentsSelected = computed(() => eligibleShipments.value.length > 0 && eligibleShipments.value.every(id => selectedShipments.value.includes(id)));
const toggleShipments = () => {
  selectedShipments.value = allShipmentsSelected.value ? selectedShipments.value.filter(id => !eligibleShipments.value.includes(id))
    : [...new Set([...selectedShipments.value, ...eligibleShipments.value])].slice(0, 50);
};
const combineModal = ref(false);
const groupForm = ref({recipient: '', contact: '', destination: '', courier: '', tracking_number: '', notes: ''});
const openCombine = () => {
  const first = deliveries.value.data.find(row => selectedShipments.value.includes(row.id));
  groupForm.value = {recipient: first?.party || '', contact: first?.contact || '', destination: first?.destination || '', courier: first?.courier || '', tracking_number: '', notes: ''};
  combineError.value = ''; combineModal.value = true;
};
const createGroup = async () => {
  if (combining.value || selectedShipments.value.length < 2) return;
  combining.value = true; combineError.value = '';
  try {
    const response = await api.post('/delivery-groups', {...groupForm.value, request_keys: selectedShipments.value});
    selectedShipments.value = []; combineModal.value = false;
    await router.push({name: 'DeliveryGroup', params: {id: response.data.id}});
  } catch (err) { combineError.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText('deliveryGroup.failed'); }
  finally { combining.value = false; }
};
const deliveries = ref({ data: [] });
const loading = ref(true);
const saving = ref(false);
const statusModal = ref(false);
const selectedDelivery = ref(null);
const openingStatus = ref('');
const statusOptions = computed(() => selectedDelivery.value?.allowed_statuses || [selectedDelivery.value?.status].filter(Boolean));
const error = ref('');
const filters = ref({ search: '' });
const statusForm = ref({ status: '', tracking_number: '', notes: '' });
const attachmentFiles = ref([]);
const attachmentDownloadError = ref('');
let searchTimer;
let refreshTimer;
const deliveryError = ref('');
const refresh = () => loadDeliveries(deliveries.value.current_page || 1);

const formatStatus = (status) => (status || '').replace(/_/g, ' ').toUpperCase();
const getDeliveryBadge = (status) => ({
  preparing: 'badge-info',
  shipped: 'badge-warning',
  in_transit: 'badge-warning',
  delivered: 'badge-success',
  cancelled: 'badge-danger',
}[status] || 'badge');

const loadDeliveries = async (page = 1) => {
  loading.value = !deliveries.value.data?.length;
  deliveryError.value = '';
  try {
    const response = await api.get('/delivery-requests', { params: { page, ...filters.value } });
    deliveries.value = response.data;
  } catch (err) {
    deliveryError.value = err.response?.data?.message || uiText('deliveryGroup.statusLoadFailed');
  } finally {
    loading.value = false;
  }
};

const debouncedLoadDeliveries = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadDeliveries(), 300);
};

const copyTrackingNumber = async (trackingNumber) => {
  try {
    await navigator.clipboard.writeText(trackingNumber);
  } catch (err) {
    console.error('Failed to copy tracking number:', err);
  }
};

const openStatusModal = async (delivery) => {
  if (openingStatus.value) return;
  openingStatus.value = delivery.id; deliveryError.value = '';
  try {
    const current = (await api.get(`/delivery-requests/${delivery.id}`)).data;
    attachmentFiles.value = []; selectedDelivery.value = current;
    statusForm.value = {status: current.status, tracking_number: current.tracking_number || '', notes: current.notes || '', courier: current.courier || '', destination: current.destination || ''};
    deliveries.value.data = deliveries.value.data.map(row => row.id === current.id ? current : row);
    error.value = ''; statusModal.value = true;
  } catch (err) { deliveryError.value = err.response?.data?.message || uiText('deliveryGroup.statusLoadFailed'); }
  finally { openingStatus.value = ''; }
};

const saveStatus = async () => {
  saving.value = true;
  error.value = '';
  try {
    const selected = selectedDelivery.value;
    const endpoint = `/delivery-requests/${selected.id}/status`;
    if (attachmentFiles.value.length) {
      const payload = new FormData();
      payload.append('_method', 'PUT');
      Object.entries(statusForm.value).forEach(([key, value]) => payload.append(key, value ?? ''));
      attachmentFiles.value.forEach(file => payload.append('attachments[]', file));
      await api.post(endpoint, payload, { headers: { 'Content-Type': 'multipart/form-data' } });
    } else {
      await api.put(endpoint, statusForm.value);
    }
    statusModal.value = false;
    await refresh();
  } catch (err) {
    error.value = err.response?.data?.message || uiText("Gagal memperbarui status pengiriman.");
  } finally {
    saving.value = false;
  }
};

const openSerialPage = delivery => router.push(delivery.id.startsWith('shipment-')
  ? {name: 'DeliveryGroup', params: {id: delivery.id.slice(9)}}
  : delivery.id.startsWith('rmagroup-')
  ? {name: 'RMAGroupSerialNumbers', params: {id: delivery.id.slice(9)}}
  : {name: 'DeliverySerialNumbers', params: {id: delivery.delivery_id || delivery.id}});

const selectAttachments = (event) => {
  const files = Array.from(event.target.files || []);
  event.target.value = '';
  if ((selectedDelivery.value?.attachments?.length || 0) + attachmentFiles.value.length + files.length > 5) {
    error.value = uiText("Maksimal 5 lampiran untuk satu pengiriman.");
    return;
  }
  if (files.some(file => file.size > 10 * 1024 * 1024)) {
    error.value = uiText("Ukuran maksimal setiap lampiran adalah 10 MB.");
    return;
  }
  error.value = '';
  attachmentFiles.value.push(...files);
};

const downloadAttachment = async (file, requestKey = selectedDelivery.value?.id) => {
  attachmentDownloadError.value = '';
  try {
    const response = await api.get(`/delivery-requests/${requestKey}/attachments/${file.id}`, { responseType: 'blob' });
    const url = URL.createObjectURL(response.data);
    const link = document.createElement('a');
    link.href = url;
    link.download = file.original_name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  } catch (err) {
    if (statusModal.value) error.value = uiText("Gagal mengunduh lampiran.");
    else attachmentDownloadError.value = uiText("Gagal mengunduh lampiran. Silakan coba lagi.");
  }
};

onMounted(() => {
  refresh();
  refreshTimer = setInterval(() => { if (!document.hidden && !statusModal.value) refresh(); }, 30000);
});
onUnmounted(() => { clearTimeout(searchTimer); clearInterval(refreshTimer); });
</script>
