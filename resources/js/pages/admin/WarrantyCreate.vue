<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center gap-4">
      <button @click="$router.push({ name: 'Warranties' })"
        class="p-2 hover:bg-gray-100 rounded-lg transition-colors">
        <span class="text-xl">←</span>
      </button>
      <div>
        <h2 class="text-2xl font-bold bg-gradient-to-r from-purple-600 to-pink-600 bg-clip-text text-transparent">
          {{ isBatch ? $t('ui.editWarrantiesTogether') : (isEditing ? $t('pageTitles.WarrantyEdit') : $t('ui.addNewWarranty')) }}
        </h2>
        <p class="text-sm text-gray-600 mt-1">{{ isEditing ? $t('ui.updateWarrantyDetails') : $t('ui.registerProductWarranties') }}</p>
      </div>
    </div>

    <!-- Form Card -->
    <div class="card p-6">
      <p v-if="loading" role="status">{{ $t('ui.memuatWarranty') }}</p>
      <p v-else-if="loadFailed" role="alert" class="text-red-600">{{ error }}</p>
      <form v-else @submit.prevent="saveWarranty" class="space-y-6">

        <div v-if="isBatch" class="space-y-3">
          <p class="font-semibold">{{ $t('ui.selectedWarrantyCount', { count: selectedWarrantyIds.length, total: batchRows.length }) }}</p>
          <div class="max-h-80 overflow-auto rounded-lg border">
            <table class="min-w-full text-sm">
              <thead class="bg-gray-50"><tr>
                <th class="p-3"><input type="checkbox" :aria-label="$t('ui.selectAllWarranties')" :checked="batchRows.length > 0 && selectedWarrantyIds.length === batchRows.length" :indeterminate="selectedWarrantyIds.length > 0 && selectedWarrantyIds.length < batchRows.length" :disabled="saving" @change="selectedWarrantyIds = $event.target.checked ? batchRows.map(row => row.id) : []" /></th>
                <th class="p-3 text-left">{{ $t('sales.product') }}</th><th class="p-3 text-left">{{ $t('ui.serialNumber') }}</th><th class="p-3 text-left">{{ $t('ui.status') }}</th>
              </tr></thead>
              <tbody><tr v-for="row in batchRows" :key="row.id" class="border-t">
                <td class="p-3"><input v-model="selectedWarrantyIds" :value="row.id" :aria-label="row.serial_number || row.warranty_code" :disabled="saving" type="checkbox" /></td>
                <td class="p-3">{{ row.product?.title || '—' }}</td><td class="p-3 font-mono">{{ row.serial_number || '—' }}</td><td class="p-3">{{ row.status === 'pending' ? $t('ui.waitingWarrantyActivation') : row.status }}</td>
              </tr></tbody>
            </table>
          </div>
        </div>

        <!-- Section: Sale Selection (Create mode) -->
        <div v-if="!isEditing">
          <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">{{ $t('labels.sale') }}</h3>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.sale') }}</label>
              <select v-model="form.sale_id" @change="loadSaleProducts" required class="input">
                <option value="">{{ $t('ui.selectSale') }}</option>
                <option v-for="sale in sales" :key="sale.id" :value="sale.id">{{ sale.invoice_number }}</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Section: Products with Serial Numbers (Create mode - multi product) -->
        <div v-if="!isEditing && saleProducts.length > 0">
          <hr class="border-gray-100 mb-6" />
          <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">
            {{ $t('ui.products2') }}{{ saleProducts.length }} {{ $t('ui.fromThisSaleSelectProductsToRegisterWarranty') }}
          </h3>
          <div class="space-y-3">
            <div v-for="item in saleProducts" :key="item.id"
              class="flex items-center gap-4 p-4 rounded-xl border transition-all duration-200"
              :class="isProductSelected(item.product_id) ? 'border-purple-300 bg-purple-50' : 'border-gray-200 bg-white hover:border-gray-300'">
              <!-- Checkbox -->
              <input type="checkbox" :value="item.product_id" v-model="selectedProductIds"
                class="w-5 h-5 rounded border-gray-300 text-purple-600 focus:ring-purple-500" />
              <!-- Product Info -->
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-800">{{ item.product?.title || item.product?.name }}</p>
                <p class="text-xs text-gray-500">{{ $t('ui.qty2') }} {{ item.quantity }}</p>
              </div>
              <!-- Serial Number Input (only if checked) -->
              <div v-if="isProductSelected(item.product_id)" class="w-64">
                <input
                  :value="getSerialNumber(item.product_id)"
                  @input="setSerialNumber(item.product_id, $event.target.value)"
                  type="text"
                  :placeholder="$t('ui.serialNumber')"
                  class="input text-sm" />
              </div>
            </div>
          </div>
          <p v-if="selectedProductIds.length === 0" class="text-sm text-amber-600 mt-2">
            {{ $t('ui.pilihMinimal1ProdukUntukMembuatWarranty') }}
          </p>
        </div>

        <!-- Section: Edit mode (single product) -->
        <div v-if="isEditing && !isBatch">
          <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">{{ $t('ui.basicInformation') }}</h3>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.warrantyCode') }}</label>
              <input v-model="form.warranty_code" readonly class="input bg-gray-50" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.serialNumber') }}</label>
              <input v-model="form.serial_number" :readonly="!!warrantyDetails?.installation_entry_id" type="text" :placeholder="$t('ui.enterSerialNumber')" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.customer') }}</label>
              <input :value="warrantyDetails?.sale?.customer_name || warrantyDetails?.sale?.customer?.name || '—'" readonly class="input bg-gray-50" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('sales.invoice') }}</label>
              <input :value="warrantyDetails?.sale?.invoice_number || warrantyDetails?.sale?.invoice?.invoice_number || '—'" readonly class="input bg-gray-50" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.deliveryShipmentNumber') }}</label>
              <input :value="warrantyDetails?.tracking_number || warrantyDetails?.sale?.delivery?.tracking_number || '—'" readonly class="input bg-gray-50" />
            </div>
          </div>
        </div>

        <hr class="border-gray-100" />

        <!-- Section: Warranty Period -->
        <div>
          <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">{{ $t('ui.warrantyPeriod') }}</h3>
          <p class="mb-4 text-sm text-gray-500">{{ $t('ui.manualWarrantyPeriodHelp') }}</p>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.status') }}</label>
              <select v-model="form.status" @change="prepareActivation" required class="input">
                <option v-if="isBatch" value="" disabled>{{ $t('ui.chooseWarrantyStatus') }}</option>
                <option value="pending">{{ $t('ui.waitingWarrantyActivation') }}</option>
                <option value="active">{{ $t('labels.active') }}</option>
                <option value="expired">{{ $t('labels.expired') }}</option>
                <option value="claimed">{{ $t('labels.claimed') }}</option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.startDate') }}</label>
              <input v-model="form.start_date" @change="defaultEndDate" type="date" :required="form.status !== 'pending'" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.endDate2') }}</label>
              <input v-model="form.end_date" type="date" :min="form.start_date" :required="form.status !== 'pending'" class="input" />
            </div>
          </div>
        </div>

        <hr class="border-gray-100" />

        <!-- Section: Notes -->
        <div v-if="!isBatch">
          <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-4">{{ $t('ui.additionalNotes2') }}</h3>
          <textarea v-model="form.notes" rows="4" :placeholder="$t('ui.addAnyAdditionalNotesAboutThisWarranty')" class="input"></textarea>
        </div>

        <!-- Error -->
        <div v-if="error" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm">{{ $ui(error) }}</div>

        <!-- Actions -->
        <div class="flex justify-between items-center pt-4 border-t">
          <p v-if="!isEditing && selectedProductIds.length > 0" class="text-sm text-gray-500">
            {{ selectedProductIds.length }} {{ $t('ui.productsSelectedWillCreate2') }} {{ selectedProductIds.length }} {{ $t('ui.warranty') }}
          </p>
          <span v-else></span>
          <div class="flex space-x-3">
            <button type="button" @click="$router.push({ name: 'Warranties' })" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="saving || (isBatch && selectedWarrantyIds.length === 0) || (!isEditing && selectedProductIds.length === 0)"
              class="px-6 py-3 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-lg hover:from-purple-700 hover:to-purple-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium disabled:opacity-50">
              {{ saving ? $t('sales.saving') : (isBatch ? $t('ui.saveSelectedWarranties', { count: selectedWarrantyIds.length }) : (isEditing ? $t('ui.updateWarranty') : `Save ${selectedProductIds.length} Warranty`)) }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { uiText } from '../../utils/uiText';

import { ref, computed, onMounted } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import api from '../../services/api';

const router = useRouter();
const route = useRoute();

const sales = ref([]);
const saleProducts = ref([]);
const saving = ref(false);
const error = ref('');
const warrantyDetails = ref(null);
const loading = ref(true);
const loadFailed = ref(false);
const batchRows = ref([]);
const selectedWarrantyIds = ref([]);

// Multi-product selection for create mode
const selectedProductIds = ref([]);
const serialNumbers = ref({}); // { product_id: 'serial_number' }

const isBatch = computed(() => route.name === 'WarrantyBatchEdit');
const isEditing = computed(() => isBatch.value || !!route.params.id);

const form = ref({
  warranty_code: '',
  serial_number: '',
  sale_id: '',
  product_id: '',
  start_date: '',
  end_date: '',
  status: 'pending',
  notes: '',
});

const localDate = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const defaultEndDate = () => {
  if (!form.value.start_date) { form.value.end_date = ''; return; }
  const [year, month, day] = form.value.start_date.split('-').map(Number);
  const lastDay = new Date(year + 1, month, 0).getDate();
  form.value.end_date = localDate(new Date(year + 1, month - 1, Math.min(day, lastDay)));
};
const prepareActivation = () => {
  if (form.value.status === 'active' && !form.value.start_date) {
    form.value.start_date = localDate(new Date());
    defaultEndDate();
  }
};

const isProductSelected = (productId) => selectedProductIds.value.includes(productId);

const getSerialNumber = (productId) => serialNumbers.value[productId] || '';

const setSerialNumber = (productId, value) => {
  serialNumbers.value[productId] = value;
};

const loadSales = async () => {
  try {
    const response = await api.get('/sales', { params: { per_page: 1000 } });
    sales.value = response.data.data;
  } catch (err) {
    console.error(err);
  }
};

const loadSaleProducts = async () => {
  if (!form.value.sale_id) {
    saleProducts.value = [];
    selectedProductIds.value = [];
    serialNumbers.value = {};
    return;
  }

  try {
    const response = await api.get(`/sales/${form.value.sale_id}`);
    saleProducts.value = response.data.items || [];
    selectedProductIds.value = [];
    serialNumbers.value = {};
  } catch (err) {
    console.error('Error loading sale products:', err);
    saleProducts.value = [];
  }
};

const loadWarranty = async () => {
  if (!route.params.id) return;

  try {
    const response = await api.get(`/warranties/${route.params.id}`);
    const warranty = response.data;
    warrantyDetails.value = warranty;
    form.value = {
      warranty_code: warranty.warranty_code,
      serial_number: warranty.serial_number || '',
      sale_id: warranty.sale_id,
      product_id: warranty.product_id,
      start_date: warranty.start_date?.split('T')[0] || '',
      end_date: warranty.end_date?.split('T')[0] || '',
      status: warranty.status,
      notes: warranty.notes || '',
    };
  } catch (err) {
    console.error('Error loading warranty:', err);
    error.value = uiText("Gagal memuat data garansi");
    loadFailed.value = true;
  }
};

const saveWarranty = async () => {
  saving.value = true;
  error.value = '';

  try {
    if (isBatch.value) {
      await api.put('/warranties/batch-edit', {
        ids: selectedWarrantyIds.value, status: form.value.status,
        start_date: form.value.start_date || null, end_date: form.value.end_date || null,
      });
    } else if (isEditing.value) {
      // Edit mode: single warranty update
      await api.put(`/warranties/${route.params.id}`, {
        ...form.value, start_date: form.value.start_date || null, end_date: form.value.end_date || null,
      });
    } else {
      // Create mode: batch create
      const items = selectedProductIds.value.map(productId => ({
        product_id: productId,
        serial_number: serialNumbers.value[productId] || null,
      }));

      await api.post('/warranties/batch', {
        sale_id: form.value.sale_id,
        start_date: form.value.start_date || null,
        end_date: form.value.end_date || null,
        status: form.value.status,
        notes: form.value.notes || null,
        items,
      });
    }
    router.push({ name: 'Warranties' });
  } catch (err) {
    error.value = err.response?.data?.message || uiText("Gagal menyimpan garansi");
  } finally {
    saving.value = false;
  }
};

onMounted(async () => {
  try {
    if (isBatch.value) {
      const response = await api.get('/warranties/batch-edit', { params: { sale_id: route.query.sale_id, project_id: route.query.project_id } });
      batchRows.value = response.data.data;
      if (!batchRows.value.length) throw new Error(uiText('Tidak ada warranty ditemukan'));
      selectedWarrantyIds.value = batchRows.value.map(row => row.id);
      const common = field => {
        const values = [...new Set(batchRows.value.map(row => row[field]?.split('T')[0] || ''))];
        return values.length === 1 ? values[0] : '';
      };
      Object.assign(form.value, { status: common('status'), start_date: common('start_date'), end_date: common('end_date') });
    } else if (isEditing.value) {
      await loadWarranty();
    } else await loadSales();
  } catch (err) {
    error.value = err.response?.data?.message || err.message || uiText('Gagal memuat data garansi');
    loadFailed.value = true;
  } finally { loading.value = false; }
});
</script>
