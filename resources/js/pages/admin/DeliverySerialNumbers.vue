<template>
  <div class="space-y-5">
    <div class="flex items-start justify-between gap-4">
      <div>
        <button @click="router.push({ name: 'Deliveries' })" class="mb-2 text-sm font-medium text-indigo-600 hover:text-indigo-800">{{ $t('ui.kembaliKeDelivery') }}</button>
        <h2 class="text-2xl font-bold text-gray-900">{{ $t('ui.serialNumber') }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ $t('ui.kelolaSerialNumberUntukSatuPengiriman') }}</p>
      </div>
      <div v-if="delivery" class="flex flex-wrap items-center gap-3">
        <span :class="getDeliveryBadge(delivery.status)">{{ formatStatus(delivery.status) }}</span>
        <button v-if="isInstallation || isTransfer || isRma || isLending || delivery.sale_id" @click="printNote" :disabled="printingNote || uploading" class="btn-primary disabled:opacity-50">
          {{ $t(printingNote ? 'deliveryNote.loading' : 'deliveryNote.print') }}
        </button>
      </div>
    </div>

    <div v-if="loading" class="card p-10 text-center text-sm text-gray-500">{{ $t('ui.loadingDeliveryData') }}</div>
    <template v-else-if="delivery">
      <div class="grid gap-4 md:grid-cols-3">
        <div class="card p-4">
          <p class="text-xs font-medium uppercase text-gray-500">{{ $t(isInstallation || isTransfer || isLending ? 'ui.transactionDocument' : 'sales.invoice') }}</p>
          <p class="mt-1 font-semibold text-gray-900">{{ delivery.sale?.invoice_number || '-' }}</p>
        </div>
        <div class="card p-4">
          <p class="text-xs font-medium uppercase text-gray-500">{{ $t(isInstallation || isTransfer || isLending ? 'ui.recipientDestination' : 'sales.customer') }}</p>
          <p class="mt-1 font-semibold text-gray-900">{{ delivery.sale?.customer_name || '-' }}</p>
        </div>
        <div class="card p-4"><p class="text-xs font-medium uppercase text-gray-500">{{ $t('deliveries.trackingNumber') }}</p><p class="mt-1 font-mono text-sm font-semibold text-gray-900">{{ delivery.tracking_number || '-' }}</p></div>
      </div>

      <div class="card p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="font-semibold text-gray-900">{{ $t('ui.daftarSerialNumber') }}</h3>
            <p class="mt-1 text-sm text-gray-500">{{ isInstallation || isTransfer ? $t('deliveryNote.importInstructions') : isLending ? $t('lendingSerials.instructions') : isRma ? $t('rmaShipping.instructions') : $t('ui.importSerialNumbersFromExcelToUpdateRecordsAndCreateWarrantiesAutomatically') }}</p>
          </div>
          <div class="flex gap-2">
            <button @click="downloadTemplate" :disabled="uploading" class="btn-secondary">{{ $t('ui.downloadTemplate') }}</button>
            <label class="btn-primary cursor-pointer">
              {{ uploading ? $t('ui.uploading') : $t('ui.importExcel') }}
              <input type="file" accept=".xlsx,.xls,.csv" @change="uploadSerialExcel" :disabled="uploading || (isRma && !canEditRma) || (isLending && !canEditLending) || (isInstallation && !canEditInstallation) || (isTransfer && !canEditTransfer)" class="hidden" />
            </label>
          </div>
        </div>

        <form v-if="isRma" @submit.prevent="saveRmaSerials" class="mb-5 space-y-4 rounded-lg border border-gray-200 p-4">
          <p class="font-semibold">{{ $t(isReplacement ? 'rmaShipping.replacement' : 'rmaShipping.repair') }}</p>
          <div>
            <label for="damaged-serials" class="mb-1 block text-sm font-medium">{{ $t('rmaShipping.damagedSerials') }} *</label>
            <textarea id="damaged-serials" v-model="damagedSerialText" :disabled="!canEditRma || uploading" required rows="3" class="input font-mono" :placeholder="$t('ui.enterOneSerialNumberPerLine')"></textarea>
            <p class="mt-1 text-xs text-gray-500">{{ $t('rmaShipping.originalCount', { count: splitSerials(damagedSerialText).length, quantity: delivery.quantity }) }}</p>
          </div>
          <div>
            <label for="damage-notes" class="mb-1 block text-sm font-medium">{{ $t('rmaShipping.damageNotes') }} *</label>
            <textarea id="damage-notes" v-model="damageNotes" :disabled="!canEditRma || uploading" required maxlength="5000" rows="3" class="input"></textarea>
          </div>
          <div v-if="isReplacement">
            <label for="outgoing-serials" class="mb-1 block text-sm font-medium">{{ $t('rmaShipping.replacementSerials') }} *</label>
            <textarea id="outgoing-serials" v-model="outgoingSerialText" :disabled="!canEditRma || uploading" required rows="3" class="input font-mono" :placeholder="$t('ui.enterOneSerialNumberPerLine')"></textarea>
            <p class="mt-1 text-xs text-gray-500">{{ $t('bulkInspection.serialCount', { count: splitSerials(outgoingSerialText).length, quantity: delivery.quantity }) }}</p>
          </div>
          <p v-else class="text-sm text-gray-600">{{ $t('rmaShipping.repairHelp') }}</p>
          <div>
            <label for="rma-product-numbers" class="mb-1 block text-sm font-medium">{{ $t('deliveryNote.productNumber') }} ({{ $t('ui.optional') }})</label>
            <textarea id="rma-product-numbers" v-model="productNumberText" :disabled="!canEditRma || uploading" rows="3" class="input font-mono"></textarea>
            <p class="mt-1 text-xs text-gray-500">{{ $t('rmaShipping.productNumberHelp') }}</p>
          </div>
          <p v-if="!canEditRma" class="text-sm text-amber-700">{{ $t('rmaShipping.locked') }}</p>
          <button v-if="canEditRma" :disabled="uploading" class="btn-primary disabled:opacity-50">{{ $t(uploading ? 'sales.saving' : 'rmaShipping.save') }}</button>
        </form>
        <form v-if="isLending" @submit.prevent="saveLendingSerials" class="mb-5 space-y-4 rounded-lg border border-gray-200 p-4">
          <div v-for="(unit, index) in lendingUnits" :key="index" class="grid gap-3 md:grid-cols-2">
            <div><label :for="`lending-serial-${index}`" class="mb-1 block text-sm font-medium">S/N {{ index + 1 }} *</label><input :id="`lending-serial-${index}`" v-model="unit.serial" required maxlength="255" :disabled="uploading || !canEditLending" class="input font-mono" /></div>
            <div><label :for="`lending-number-${index}`" class="mb-1 block text-sm font-medium">{{ $t('deliveryNote.productNumber') }} ({{ $t('ui.optional') }})</label><input :id="`lending-number-${index}`" v-model="unit.number" maxlength="255" :disabled="uploading || !canEditLending" class="input font-mono" /></div>
          </div>
          <p v-if="!canEditLending" class="text-sm text-amber-700">{{ $t('lendingSerials.locked') }}</p>
          <button v-if="canEditLending" :disabled="uploading" class="btn-primary disabled:opacity-50">{{ $t(uploading ? 'sales.saving' : 'lendingSerials.save') }}</button>
        </form>
        <div v-if="isInstallation && delivery.product_selectable && canEditInstallation" class="mb-5 space-y-3 rounded-lg border border-gray-200 p-4">
          <p class="text-sm font-medium">{{ delivery.item_name }}</p>
          <label class="block text-sm">{{ $t('projectCreate.searchProduct') }}<input v-model="installationSearch" @input="searchInstallationProducts" type="search" class="input mt-1" /></label>
          <label class="block text-sm">{{ $t('sales.product') }}<select v-model="installationProductId" class="input mt-1"><option value="">{{ $t('projectCreate.selectProduct') }}</option><option v-for="product in installationProducts" :key="product.id" :value="product.id">{{ product.title }}{{ product.sku ? ` — ${product.sku}` : '' }}</option></select></label>
        </div>
        <div v-if="!isRma && !isLending" class="mb-5 space-y-3 rounded-lg border border-gray-200 p-4">
          <p class="text-sm font-medium">{{ $t('deliveryNote.packingSettings') }}</p>
          <p class="text-xs text-gray-500">{{ $t('deliveryNote.importInstructions') }}</p>
          <div v-for="product in packingProducts" :key="product.id" class="flex flex-wrap items-center gap-3">
            <label :for="`box-size-${product.id}`" class="min-w-48 text-sm">{{ product.name }}</label>
            <input :id="`box-size-${product.id}`" v-model.number="boxSizes[product.id]" type="number" min="1" max="100000" step="1" class="input w-24" />
            <span class="text-xs text-gray-500">{{ $t('deliveryNote.unitsPerBox') }}</span>
          </div>
        </div>
        <p v-if="uploadMessage" class="mb-4 rounded-lg p-3 text-sm" :class="uploadError ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-700'">{{ uploadMessage }}</p>
        <div v-if="uploadErrors.length" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
          <p class="font-medium">{{ $t('ui.catatanImport') }}</p>
          <ul class="mt-1 list-inside list-disc text-xs"><li v-for="(item, index) in uploadErrors" :key="index">{{ item }}</li></ul>
        </div>

        <div v-if="displayItems.length" class="divide-y divide-gray-100 rounded-lg border border-gray-200">
          <div v-for="item in displayItems" :key="item.id" class="flex items-center justify-between gap-4 p-4">
            <div>
              <p class="text-sm font-medium text-gray-900">{{ item.product?.title || item.product?.name || $t('sales.product') }}</p>
              <p class="mt-1 text-xs text-gray-500">{{ $t('ui.qty2') }} {{ item.quantity }}</p>
            </div>
            <div v-if="item.serial_number" class="text-right">
              <code class="rounded bg-green-50 px-3 py-1.5 font-mono text-xs text-green-800">{{ item.serial_number }}</code>
              <p v-if="item.product_number !== null && item.product_number !== undefined && item.product_number !== ''" class="mt-2 font-mono text-xs text-gray-600">{{ $t('deliveryNote.productNumber') }}: {{ item.product_number }}</p>
              <p v-if="item.box_number" class="mt-1 text-xs text-gray-500">{{ $t('deliveryNote.box') }} {{ item.box_number }}</p>
            </div>
            <span v-else class="text-sm text-gray-400">{{ $t('ui.belumAdaSerial') }}</span>
          </div>
        </div>
        <p v-else class="py-6 text-center text-sm text-gray-500">{{ $t('ui.noItemsForThisShipmentYet') }}</p>
      </div>
    </template>
    <div v-else class="card p-10 text-center text-sm text-red-600">{{ $t('ui.deliveryDataNotFound') }}</div>
  </div>
</template>

<script setup>
import { uiText } from '../../utils/uiText';

import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../services/api';
import { printDeliveryNote } from '../../utils/printDeliveryNote';
import { useAuthStore } from '../../stores/auth';

const printingNote = ref(false);
const printNote = async () => {
  printingNote.value = true;
  try { await printDeliveryNote(isInstallation || isRma || isInstallation || isTransfer || isLending ? String(route.params.id) : `sale-${delivery.value.sale_id}`); }
  catch (error) { alert(error.message); }
  finally { printingNote.value = false; }
};

const route = useRoute();
const router = useRouter();
const isRma = String(route.params.id).startsWith('rma-');
const isTransfer = String(route.params.id).startsWith('transfer-');
const isLending = String(route.params.id).startsWith('lending-');
const isInstallation = String(route.params.id).startsWith('installation-');
const projectItems = data => {
  const items = (data.serial_numbers || []).map((serial, index) => ({id:index, product_id:data.product?.id, product:data.product, quantity:1,
    serial_number:serial, product_number:data.product_numbers?.[index] ?? null, ...(data.serial_packing?.[index] || {})}));
  const remaining = Number(data.quantity) - items.length;
  if (remaining > 0) items.push({id:'pending',product_id:data.product?.id,product:data.product,quantity:remaining});
  return items;
};
const apiPath = isInstallation ? `/installation-shipments/${String(route.params.id).slice(13)}` : isLending ? `/lendings/${String(route.params.id).slice(8)}` : isTransfer ? `/stock-transfers/${String(route.params.id).slice(9)}` : isRma ? `/rma-shipments/${String(route.params.id).slice(4)}` : `/deliveries/${route.params.id}`;
const normalizeDelivery = (data) => isInstallation ? {
  ...data,
  items: projectItems(data),
} : isLending ? {
  ...data, lending_status: data.status, status: data.shipping_status,
  sale: {invoice_number: data.lending_code, customer_name: data.borrower_name},
  items: data.serial_numbers?.length ? data.serial_numbers.map((serial, index) => ({id: index, product: data.product, quantity: 1,
    serial_number: serial, product_number: data.product_numbers?.[index] ?? null})) : [{id: 0, product: data.product, quantity: data.quantity}],
} : isTransfer ? {
  ...data,
  status: ({ pending: 'preparing', completed: 'delivered' })[data.status] || data.status,
  sale: { invoice_number: data.transfer_code, customer_name: data.to_warehouse?.name },
  items: projectItems(data),
} : isRma ? {
  ...data,
  sale: data.rma?.sale,
  items: (data.serial_numbers?.length ? data.serial_numbers : [null]).map((sn, index) => ({
    id: index, product: data.product, quantity: sn ? 1 : data.quantity, serial_number: sn, product_number: data.product_numbers?.[index] ?? null,
  })),
} : data;
const delivery = ref(null);
const auth = useAuthStore();
const lendingUnits = ref([]);
const canEditLending = computed(() => delivery.value?.serials_editable && ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const initializeLendingSerials = () => {
  if (!isLending) return;
  lendingUnits.value = Array.from({length: Number(delivery.value.quantity)}, (_, index) => ({serial: delivery.value.serial_numbers?.[index] ?? '', number: delivery.value.product_numbers?.[index] ?? ''}));
};
const saveLendingSerials = async () => {
  if (uploading.value || !canEditLending.value) return;
  uploading.value = true; uploadError.value = false; uploadMessage.value = '';
  try {
    const response = await api.post(`${apiPath}/serials`, {serial_numbers: lendingUnits.value.map(unit => unit.serial.trim()),
      product_numbers: lendingUnits.value.map(unit => unit.number.trim() === '' ? null : unit.number.trim())});
    delivery.value = normalizeDelivery(response.data); initializeLendingSerials();
    uploadMessage.value = uiText('lendingSerials.saved');
  } catch (err) {
    uploadError.value = true; uploadMessage.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText('lendingSerials.failed');
  } finally {uploading.value = false;}
};
const damagedSerialText = ref(''), damageNotes = ref(''), outgoingSerialText = ref('');
const productNumberText = ref(''), initialProductNumberText = ref('');
const numberLines = (value, quantity) => {
  const values = value.split(/\r?\n/).map(number => number.trim() === '' ? null : number.trim());
  while (values.length > quantity && values.at(-1) === null) values.pop();
  while (values.length < quantity) values.push(null);
  return values;
};
const splitSerials = value => value.split(/[\n,]+/).map(sn => sn.trim()).filter(Boolean);
const isReplacement = computed(() => delivery.value?.rma?.resolution === 'replace');
const canEditRma = computed(() => delivery.value?.status === 'pending' && delivery.value?.rma?.status === 'processed' && ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const initializeRmaSerials = () => {
  if (!isRma) return;
  const data = delivery.value;
  const original = splitSerials(data.rma?.returned_serial_number || data.rma?.serial_number || '');
  damagedSerialText.value = (data.damaged_serial_numbers?.length ? data.damaged_serial_numbers : original).join('\n');
  damageNotes.value = data.damage_notes || data.rma?.condition || '';
  outgoingSerialText.value = (data.serial_numbers || []).join('\n');
  productNumberText.value = (data.product_numbers || []).map(number => number ?? '').join('\n');
  initialProductNumberText.value = productNumberText.value;
};
const saveRmaSerials = async () => {
  if (uploading.value || !canEditRma.value) return;
  uploading.value = true; uploadMessage.value = ''; uploadError.value = false;
  try {
    const response = await api.post(`${apiPath}/serials`, { damaged_serial_numbers: splitSerials(damagedSerialText.value),
      damage_notes: damageNotes.value.trim(), ...(isReplacement.value ? { serial_numbers: splitSerials(outgoingSerialText.value) } : {}),
      ...(productNumberText.value.trim() !== '' || productNumberText.value !== initialProductNumberText.value ? {product_numbers: numberLines(productNumberText.value, delivery.value.quantity)} : {}) });
    delivery.value = normalizeDelivery(response.data.shipment);
    initializeRmaSerials();
    uploadMessage.value = uiText('rmaShipping.saved');
  } catch (err) {
    uploadError.value = true;
    uploadMessage.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText('rmaShipping.failed');
  } finally { uploading.value = false; }
};
const boxSizes = ref({});
const packingProducts = computed(() => {
  if (isInstallation || isTransfer) {
    const product = (isInstallation && installationProductId.value ? installationProducts.value.find(product => product.id === Number(installationProductId.value)) : null) || delivery.value?.product;
    return product ? [{id:product.id, name:product.title, quantity:Number(delivery.value.quantity)}] : [];
  }
  const products = new Map();
  for (const item of delivery.value?.sale?.items || delivery.value?.items || []) {
    const id = item.product_id;
    if (!id) continue;
    if (!products.has(id)) products.set(id, { id, name: item.product?.title || item.product?.name || String(id), quantity: 0 });
    products.get(id).quantity += Number(item.quantity) || 0;
  }
  return [...products.values()];
});
const displayItems = computed(() => {
  if (delivery.value?.items?.length) return delivery.value.items;
  return packingProducts.value.map(product => ({
    id: `pending-${product.id}`,
    product_id: product.id,
    product: { title: product.name },
    quantity: product.quantity,
    serial_number: null,
  }));
});
const initializeBoxSizes = () => {
  for (const product of packingProducts.value) {
    boxSizes.value[product.id] = delivery.value.items?.find(item => item.product_id === product.id && item.units_per_box)?.units_per_box || product.quantity || 1;
  }
};

const installationProductId = ref(''), installationSearch = ref(''), installationProducts = ref([]);
const canEditInstallation = computed(() => delivery.value?.serials_editable && ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const canEditTransfer = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role) &&
  (delivery.value?.status === 'preparing' || (delivery.value?.status === 'in_transit' && !delivery.value?.serial_numbers?.length)));
let installationSearchRequest = 0;
const searchInstallationProducts = async () => {
  const id = ++installationSearchRequest;
  try {
    const response = await api.get('/products', {params: {search: installationSearch.value, per_page:100}});
    if (id === installationSearchRequest) installationProducts.value = [...new Map([...(response.data.data || []).filter(product => !product.is_asset), ...(delivery.value?.product ? [delivery.value.product] : [])].map(product => [product.id, product])).values()];
  } catch { uploadError.value = true; uploadMessage.value = uiText('projectCreate.loadError'); }
};
const loading = ref(true);
const uploading = ref(false);
const uploadMessage = ref('');
const uploadError = ref(false);
const uploadErrors = ref([]);

const formatStatus = (status) => (status || '').replace(/_/g, ' ').toUpperCase();
const getDeliveryBadge = (status) => ({
  preparing: 'badge-info', shipped: 'badge-warning', in_transit: 'badge-warning', delivered: 'badge-success', cancelled: 'badge-danger',
}[status] || 'badge');

const loadDelivery = async () => {
  loading.value = true;
  try {
    const response = await api.get(apiPath);
    delivery.value = normalizeDelivery(response.data);

    if (isInstallation) {
      installationProductId.value = response.data.product?.id || '';
      productNumberText.value = (response.data.product_numbers || []).map(number => number ?? '').join('\n');
      if (response.data.product_selectable) await searchInstallationProducts();
    }
    initializeLendingSerials();
    initializeBoxSizes();
    initializeRmaSerials();
  } catch (err) {
    console.error('Gagal memuat pengiriman:', err);
  } finally {
    loading.value = false;
  }
};

const downloadTemplate = async () => {
  try {
    if (!isRma && !isLending && Object.values(boxSizes.value).some(size => !Number.isInteger(size) || size < 1 || size > 100000)) {
      throw new Error(uiText('deliveryNote.invalidBoxSize'));
    }
    const response = await api.get(`${apiPath}/serial-template`, { responseType: 'blob', params: isRma || isLending ? {} : { box_sizes: boxSizes.value,
      ...(isInstallation && installationProductId.value ? {product_id:installationProductId.value} : {}) } });
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement('a');
    link.href = url;
    link.download = `serial_template_${delivery.value?.tracking_number || route.params.id}.xlsx`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  } catch (err) {
    uploadError.value = true;
    uploadMessage.value = err.message === uiText('deliveryNote.invalidBoxSize') ? err.message : uiText("Gagal mengunduh template nomor seri.");
  }
};

const uploadSerialExcel = async (event) => {
  const file = event.target.files[0];
  if (!file) return;

  uploading.value = true;
  uploadMessage.value = '';
  uploadError.value = false;
  uploadErrors.value = [];
  const formData = new FormData();
  formData.append('file', file);
  if (isInstallation && installationProductId.value) formData.append('product_id', installationProductId.value);

  try {
    const response = await api.post(`${apiPath}/import-serials`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    delivery.value = normalizeDelivery(isLending ? response.data.lending : isRma ? response.data.shipment : response.data.delivery);
    initializeLendingSerials();
    initializeRmaSerials();
    initializeBoxSizes();
    uploadMessage.value = isLending ? uiText('lendingSerials.saved') : response.data.message;
    uploadErrors.value = response.data.errors || [];
  } catch (err) {
    uploadError.value = true;
    uploadMessage.value = err.response?.data?.message || uiText("Gagal mengimpor nomor seri.");
  } finally {
    uploading.value = false;
    event.target.value = '';
  }
};

watch(packingProducts, initializeBoxSizes);
onMounted(loadDelivery);
</script>
