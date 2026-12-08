<template>
  <div class="space-y-6 animate-fade-in">
    <!-- Header -->
    <div class="flex flex-wrap justify-between items-center gap-3">
      <div>
        <h2 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $t('pageTitles.Purchases') }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ $t('purchasePage.subtitle') }}</p>
      </div>
      <button
        @click="$router.push({ name: 'Purchases' })"
        class="px-4 sm:px-6 py-2.5 bg-linear-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:from-blue-700 hover:to-blue-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium text-sm"
      >
        {{ $t('sales.previous') }}
      </button>
    </div>

    <!-- Purchases Table -->
    

    <!-- Create Purchase Modal -->
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
      <div class="p-4 sm:p-6">
        <h3 class="text-2xl font-bold mb-6 bg-linear-to-r from-blue-600 to-cyan-600 bg-clip-text text-transparent">{{ $t(purchaseTypes.find(type => type.value === form.transaction_type).label) }}</h3>
        
        <form @submit.prevent="savePurchase" class="space-y-6">
          <label class="block text-sm font-medium text-gray-700">{{ $t('purchasePage.type') }}
            <select v-model="form.transaction_type" @change="form.po_number = purchaseTypes.find(type => type.value === form.transaction_type).prefix + '-' + Date.now()" class="input mt-1">
              <option v-for="type in purchaseTypes" :key="type.value" :value="type.value">{{ $t(type.label) }}</option>
            </select>
          </label>
          <!-- Supplier Information -->
          <div class="p-4 bg-blue-50 rounded-lg">
            <h4 class="font-semibold text-gray-900 mb-3">{{ $t('ui.supplierInformation') }}</h4>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('purchasePage.number') }}</label>
                <input v-model="form.po_number" required class="input" placeholder="PO-001" />
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.orderDate') }}</label>
                <input v-model="form.order_date" type="date" required class="input" />
              </div>
              <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.supplier') }}</label>
                <div class="flex flex-col sm:flex-row gap-2">
                  <select v-model="form.supplier_id" @change="onSupplierSelect" class="input flex-1">
                    <option value="">{{ $t('ui.selectSupplier') }}</option>
                    <option v-for="s in supplierList" :key="s.id" :value="s.id">
                      {{ s.company ? `${s.company} (${s.name})` : s.name }} — {{ s.phone || '' }}
                    </option>
                  </select>
                  <button type="button" @click="showSupplierModal = true" class="btn-secondary text-sm whitespace-nowrap">{{ $t('ui.newSupplier') }}</button>
                </div>
              </div>
              <div v-if="!form.supplier_id">
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.supplierName') }}</label>
                <input v-model="form.supplier_name" :required="!form.supplier_id" class="input" />
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('nav.warehouses') }}</label>
                <select v-model="form.warehouse_id" class="input">
                  <option value="">{{ $t('ui.defaultWarehouse') }}</option>
                  <option v-for="wh in warehouses" :key="wh.id" :value="wh.id">{{ wh.name }}</option>
                </select>
              </div>
              <div v-if="!form.supplier_id">
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.phone') }}</label>
                <input v-model="form.supplier_phone" class="input" />
              </div>
              <div v-if="!form.supplier_id" class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.address') }}</label>
                <textarea v-model="form.supplier_address" rows="2" class="input"></textarea>
              </div>
              <div v-if="form.supplier_id" class="sm:col-span-2">
                <div class="p-2 bg-white rounded border border-blue-200 text-sm text-gray-600">
                  <strong>{{ selectedSupplierInfo?.company || selectedSupplierInfo?.name }}</strong>
                  <span v-if="selectedSupplierInfo?.phone"> — {{ selectedSupplierInfo.phone }}</span>
                  <span v-if="selectedSupplierInfo?.address" class="block text-xs text-gray-500 mt-1">{{ selectedSupplierInfo.address }}</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Line Items -->
          <div class="p-4 bg-cyan-50 rounded-lg">
            <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
              <h4 class="font-semibold text-gray-900">{{ $t('ui.purchaseItems') }}</h4>
              <div class="flex flex-wrap gap-2 w-full sm:w-auto">
                <input 
                  v-model="productSearch" 
                  type="text" 
                  :placeholder="$t('sales.searchProducts')"
                  class="input text-sm w-full sm:w-48"
                />
                <button type="button" @click="showProductModal = true" class="btn-secondary text-sm">{{ $t('sales.newProduct') }}</button>
                <button type="button" @click="addLineItem" class="btn-primary text-sm">{{ $t('sales.addItem') }}</button>
              </div>
            </div>
            <div class="space-y-3">
              <div v-for="(item, index) in form.items" :key="index" data-testid="purchase-line-item" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end p-3 bg-white rounded-lg shadow-sm">
                <div class="sm:col-span-5">
                  <label class="block text-xs font-medium text-gray-700 mb-1">{{ $t('sales.product') }}</label>
                  <div class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600">
                    <label class="flex items-center gap-1.5">
                      <input v-model="item.isService" type="checkbox" @change="if (item.isService) { item.manual = false; item.product_id = ''; } else { item.description = ''; }" />
                      {{ $t('purchasePage.serviceItem') }}
                    </label>
                    <label class="flex items-center gap-1.5">
                      <input v-model="item.manual" type="checkbox" @change="if (item.manual) { item.isService = false; item.product_id = ''; } else { item.description = ''; }" />
                      {{ $t('purchasePage.manualItem') }}
                    </label>
                  </div>
                  <input v-if="item.manual || item.isService" v-model="item.description" required maxlength="255" :placeholder="$t(item.isService ? 'purchasePage.serviceName' : 'purchasePage.itemName')" :aria-label="$t(item.isService ? 'purchasePage.serviceName' : 'purchasePage.itemName')" class="input text-sm" />
                  <select v-else v-model="item.product_id" @change="updatePrice(index)" required class="input text-sm">
                    <option value="">{{ productSearch.trim() ? `${$t('sales.selectProduct')} (${filteredProducts.length}/${products.length})` : $t('sales.selectProduct') }}</option>
                    <option v-for="product in filteredProducts" :key="product.id" :value="product.id">
                      {{ product.title || product.name }} - {{ product.brand }} ({{ product.sku }})
                    </option>
                  </select>
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-xs font-medium text-gray-700 mb-1">{{ $t('sales.quantity') }}</label>
                  <input v-model.number="item.quantity" type="number" min="1" required class="input text-sm" />
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-xs font-medium text-gray-700 mb-1">{{ $t('labels.pricing') }}</label>
                  <input v-model.number="item.unit_price" type="number" step="0.01" required class="input text-sm" />
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-xs font-medium text-gray-700 mb-1">{{ $t('sales.subtotal') }}</label>
                  <input :value="formatPrice(item.quantity * item.unit_price)" disabled class="input text-sm bg-gray-50" />
                </div>
                <div class="sm:col-span-1">
                  <button type="button" @click="removeLineItem(index)" class="btn-danger text-sm w-full">×</button>
                </div>
              </div>
            </div>
            <p class="mt-3 text-xs text-gray-600">{{ $t('purchasePage.manualItemHelp') }}</p>
            <div class="mt-4 text-right">
              <p class="text-lg font-bold text-gray-900">Total: Rp {{ formatPrice(calculateTotal()) }}</p>
            </div>
          </div>

          <!-- Additional Info -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700">
                {{ $t('purchasePage.destination') }}
                <select v-model="form.is_for_asset" name="purchase_destination" class="input mt-1">
                  <option :value="false">{{ $t('purchasePage.destination_inventory') }}</option>
                  <option :value="true">{{ $t('purchasePage.destination_asset') }}</option>
                </select>
              </label>
            </div>
            <div class="sm:col-span-2">
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.progress.notes') }}</label>
              <textarea v-model="form.notes" rows="2" class="input"></textarea>
            </div>
          </div>

          <div v-if="['request', 'quotation'].includes(form.transaction_type)" class="bg-blue-50 border border-blue-200 p-3 rounded-lg text-sm text-blue-700">{{ $t('purchasePage.preliminaryNote') }}</div>
          <div v-else-if="!form.is_for_asset" class="bg-blue-50 border border-blue-200 p-3 rounded-lg text-sm text-blue-700">
            <strong>{{ $t('ui.note') }}</strong> {{ $t('ui.purchaseAkanDibuatDenganStatus') }} <strong>{{ $t('labels.unpaid') }}</strong>{{ $t('ui.paymentsAreMadeOnThe') }} <strong>{{ $t('pageTitles.Accounting') }}</strong>{{ $t('ui.stockAkanDitambahkanOtomatisSetelahPembayaranDiConfirm') }}
          </div>

          <div v-if="form.is_for_asset" class="bg-amber-50 border border-amber-200 p-3 rounded-lg text-sm text-amber-700">
            <strong>{{ $t('ui.note') }}</strong> {{ $t('ui.pembelianIniAkanDicatatSebagaiAssetProdukTidakAkanMasukStockPenjualan') }}
          </div>

          <div v-if="error" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm border border-red-200">{{ $ui(error) }}</div>

          <div class="flex justify-end space-x-3 pt-4 border-t">
            <button type="button" @click="router.push({ name: 'Purchases' })" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="saving" class="btn-primary">
              {{ saving ? $t('sales.saving') : $t('purchasePage.save') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Quick Add Product Modal -->
    <div v-if="showProductModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md">
        <h3 class="text-xl font-bold mb-4">{{ $t('ui.quickAddProduct') }}</h3>
        
        <form @submit.prevent="saveProduct" class="space-y-3">
          <label class="flex items-center gap-2 text-sm text-gray-700">
            <input v-model="saveToProducts" type="checkbox" />
            {{ $t('purchasePage.saveToProducts') }}
          </label>
          <p v-if="!saveToProducts" class="text-xs text-gray-600">{{ $t('purchasePage.manualItemHelp') }}</p>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.productTitle') }}</label>
            <input v-model="productForm.title" required class="input" />
          </div>
          <div v-if="saveToProducts">
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.brand2') }}</label>
            <input v-model="productForm.brand" required class="input" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.price') }}</label>
              <input v-model.number="productForm.price" type="number" step="0.01" required class="input" />
            </div>
            <div v-if="saveToProducts">
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('sales.stock') }}</label>
              <input v-model.number="productForm.stock" type="number" class="input" />
            </div>
          </div>

          <div v-if="productError" class="bg-red-50 text-red-600 p-2 rounded text-sm">{{ $ui(productError) }}</div>

          <div class="flex justify-end space-x-2 pt-3">
            <button type="button" @click="showProductModal = false" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="savingProduct" class="btn-primary">
              {{ savingProduct ? $t('sales.saving') : $t('ui.addProduct') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Quick Add Supplier Modal -->
    <div v-if="showSupplierModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-xl font-bold mb-4 bg-linear-to-r from-amber-600 to-orange-600 bg-clip-text text-transparent">{{ $t('ui.quickAddSupplier') }}</h3>
        
        <form @submit.prevent="saveNewSupplier" class="space-y-3">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.contactName') }}</label>
            <input v-model="supplierForm.name" required class="input" />
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.company') }}</label>
            <input v-model="supplierForm.company" class="input" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.phone') }}</label>
              <input v-model="supplierForm.phone" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.email') }}</label>
              <input v-model="supplierForm.email" type="email" class="input" />
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.address') }}</label>
            <textarea v-model="supplierForm.address" rows="2" class="input"></textarea>
          </div>

          <div v-if="supplierError" class="bg-red-50 text-red-600 p-2 rounded text-sm">{{ $ui(supplierError) }}</div>

          <div class="flex justify-end space-x-2 pt-3">
            <button type="button" @click="showSupplierModal = false" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="savingSupplier" class="px-4 py-2 bg-linear-to-r from-amber-600 to-orange-600 text-white rounded-lg hover:from-amber-700 hover:to-orange-700 transition-all text-sm font-medium disabled:opacity-50">
              {{ savingSupplier ? $t('sales.saving') : $t('ui.addSupplier2') }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText, uiLocale } from '../../utils/uiText';

import { ref, computed, onMounted } from 'vue';
import api from '../../services/api';
import { useRoute, useRouter } from 'vue-router';
import { purchaseTypes } from '../../utils/purchaseTypes';
const route = useRoute();
const router = useRouter();
const initialType = purchaseTypes.some(type => type.value === route.query.type) ? route.query.type : 'order';

const purchases = ref({ data: [] });
const products = ref([]);
const warehouses = ref([]);
const loading = ref(true);
const showModal = ref(false);
const showProductModal = ref(false);
const saveToProducts = ref(true);
const showSupplierModal = ref(false);
const saving = ref(false);
const savingProduct = ref(false);
const savingSupplier = ref(false);
const error = ref('');
const productError = ref('');
const supplierError = ref('');
const productSearch = ref('');
const supplierList = ref([]);
const selectedSupplierInfo = ref(null);

const form = ref({
  transaction_type: initialType,
  po_number: `${purchaseTypes.find(type => type.value === initialType).prefix}-${Date.now()}`,
  supplier_id: '',
  supplier_name: '',
  supplier_address: '',
  supplier_phone: '',
  warehouse_id: '',
  order_date: new Date().toISOString().split('T')[0],
  is_for_asset: false,
  notes: '',
  items: [{ product_id: '', description: '', manual: false, quantity: 1, unit_price: 0 }],
});

const supplierForm = ref({
  name: '',
  company: '',
  phone: '',
  email: '',
  address: '',
});

const productForm = ref({
  title: '',
  brand: '',
  price: 0,
  stock: 0,
  sku: '',
});

const normalizeSearch = (value) => String(value ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '');

const filteredProducts = computed(() => {
  const raw = productSearch.value.trim();
  if (!raw) return products.value;
  const compact = normalizeSearch(raw);
  const tokens = raw.toLowerCase().split(/\s+/).filter(Boolean);
  return products.value.filter(p => {
    const haystack = [p.title, p.name, p.brand, p.sku, p.category, p.subtitle]
      .map(v => String(v ?? '').toLowerCase()).join(' ');
    const compactHaystack = normalizeSearch(haystack);
    return tokens.every(t => haystack.includes(t)) || (compact && compactHaystack.includes(compact));
  });
});

const formatPrice = (price) => {
  return new Intl.NumberFormat(uiLocale()).format(price || 0);
};

const loadProducts = async () => {
  try {
    const response = await api.get('/products', { params: { per_page: 1000 } });
    products.value = response.data.data;
  } catch (err) {
    console.error('Gagal memuat produk:', err);
  }
};

const loadWarehouses = async () => {
  try {
    const response = await api.get('/warehouses', { params: { per_page: 200 } });
    warehouses.value = response.data.data || response.data || [];
  } catch (err) {
    console.error('Gagal memuat gudang:', err);
  }
};

const loadSuppliers = async () => {
  try {
    const response = await api.get('/suppliers', { params: { all: true } });
    supplierList.value = response.data;
  } catch (err) {
    console.error('Gagal memuat pemasok:', err);
  }
};

const onSupplierSelect = () => {
  const supplier = supplierList.value.find(s => s.id == form.value.supplier_id);
  selectedSupplierInfo.value = supplier || null;
  if (supplier) {
    form.value.supplier_name = supplier.company ? `${supplier.company} (${supplier.name})` : supplier.name;
    form.value.supplier_phone = supplier.phone || '';
    form.value.supplier_address = supplier.address || '';
  }
};

const addLineItem = () => {
  form.value.items.push({ product_id: '', description: '', manual: false, quantity: 1, unit_price: 0 });
};

const removeLineItem = (index) => {
  form.value.items.splice(index, 1);
};

const updatePrice = (index) => {
  const product = products.value.find(p => p.id == form.value.items[index].product_id);
  if (product) {
    form.value.items[index].unit_price = product.price;
  }
};

const calculateTotal = () => {
  return form.value.items.reduce((sum, item) => sum + (item.quantity * item.unit_price), 0);
};

const savePurchase = async () => {
  saving.value = true;
  error.value = '';
  
  try {
    await api.post('/purchases', {
      ...form.value,
      items: form.value.items.map(({ manual, isService, product_id, description, ...item }) => ({
        ...item,
        product_id: (manual || isService) ? null : product_id,
        description: (manual || isService) ? description.trim() : null,
        ...(isService ? { is_for_asset: false } : {}),
      })),
    });
    await router.push({ name: 'Purchases', query: { type: form.value.transaction_type } });
  } catch (err) {
    error.value = err.response?.data?.message || uiText("Gagal membuat pesanan pembelian");
  } finally {
    saving.value = false;
  }
};

const saveProduct = async () => {
  if (!saveToProducts.value) {
    const item = { product_id: '', description: productForm.value.title.trim(), manual: true, quantity: 1, unit_price: productForm.value.price };
    if (!item.description) return;
    const emptyIndex = form.value.items.findIndex(row => !row.product_id && !row.description);
    if (emptyIndex === -1) form.value.items.push(item);
    else form.value.items.splice(emptyIndex, 1, item);
    showProductModal.value = false;
    productForm.value = { title: '', brand: '', price: 0, stock: 0, sku: '' };
    return;
  }
  savingProduct.value = true;
  productError.value = '';
  
  try {
    productForm.value.sku = `SKU-${Date.now()}`;
    productForm.value.stock = productForm.value.stock || 0;
    const response = await api.post('/products', productForm.value);
    
    products.value.push(response.data);
    showProductModal.value = false;
    productForm.value = { title: '', brand: '', price: 0, stock: 0, sku: '' };
    
    alert(uiText("Produk berhasil ditambahkan!"));
  } catch (err) {
    productError.value = err.response?.data?.message || uiText("Gagal menambahkan produk");
  } finally {
    savingProduct.value = false;
  }
};

const saveNewSupplier = async () => {
  savingSupplier.value = true;
  supplierError.value = '';
  try {
    const response = await api.post('/suppliers', supplierForm.value);
    supplierList.value.push(response.data);
    form.value.supplier_id = response.data.id;
    onSupplierSelect();
    showSupplierModal.value = false;
    supplierForm.value = { name: '', company: '', phone: '', email: '', address: '' };
  } catch (err) {
    supplierError.value = err.response?.data?.message || uiText("Gagal menambahkan pemasok");
  } finally {
    savingSupplier.value = false;
  }
};

onMounted(() => {
  loadProducts();
  loadWarehouses();
  loadSuppliers();
});
</script>
