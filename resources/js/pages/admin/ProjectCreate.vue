<template>
  <div class="space-y-6 max-w-6xl mx-auto">
    <router-link :to="{ name: 'ProjectInvestments' }" class="text-indigo-600 hover:underline">{{ t('projectsPage.back') }}</router-link>
    <div><h1 class="text-2xl font-bold text-gray-900">{{ t('projectCreate.title') }}</h1><p class="text-sm text-gray-500 mt-1">{{ t('projectCreate.subtitle') }}</p></div>
    <p v-if="!canManage" role="alert" class="card p-6 text-red-700">{{ t('projectCreate.readOnly') }}</p>
    <div v-else-if="loading" class="card p-8">{{ t('common.loading') }}</div>
    <div v-else-if="loadError" role="alert" class="card p-6 text-red-700"><p>{{ loadError }}</p><button @click="loadOptions" class="btn-secondary mt-3">{{ t('projectsPage.retry') }}</button></div>
    <form v-else @submit.prevent="submit" class="space-y-6">
      <fieldset :disabled="saving || importing" class="space-y-6 disabled:opacity-70">
        <section class="card p-6 space-y-4">
          <h2 class="text-lg font-semibold">{{ t('projectsPage.type') }}</h2>
          <div class="grid sm:grid-cols-3 gap-3">
            <label v-for="type in projectTypes" :key="type" :class="form.type === type ? 'border-cyan-600 bg-cyan-50' : 'border-gray-200'" class="flex items-start gap-3 rounded-xl border p-4 cursor-pointer">
              <input v-model="form.type" type="radio" name="project-type" :value="type" class="mt-1" />
              <span><strong class="block text-sm">{{ t(projectTypeKey(type)) }}</strong><span class="block mt-2 text-xs text-gray-600">{{ t(`projectCreate.flow.${type}`) }}</span></span>
            </label>
          </div>
        </section>

        <section class="card p-6 space-y-4">
          <h2 class="text-lg font-semibold">{{ t('projectCreate.customer') }}</h2>
          <div class="flex flex-wrap gap-5 text-sm">
            <label><input v-model="customerMode" type="radio" value="existing" name="customer-mode" /> {{ t('projectCreate.existingCustomer') }}</label>
            <label><input v-model="customerMode" type="radio" value="new" name="customer-mode" /> {{ t('projectCreate.newCustomer') }}</label>
          </div>
          <div v-if="customerMode === 'existing'" class="grid sm:grid-cols-2 gap-4">
            <label class="block text-sm">{{ t('projectCreate.searchCustomer') }}<input v-model="customerSearch" type="search" class="input mt-1" /></label>
            <label class="block text-sm">{{ t('projectCreate.selectCustomer') }}
              <select v-model="form.customer_id" required @change="fillCustomer" class="input mt-1" name="customer_id">
                <option value="">{{ t('projectCreate.selectCustomer') }}</option>
                <option v-for="customer in matchingCustomers" :key="customer.id" :value="customer.id">{{ customer.name }}{{ customer.company ? ` — ${customer.company}` : '' }}{{ customer.phone ? ` (${customer.phone})` : '' }}</option>
              </select>
            </label>
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block text-sm">{{ t('projectCreate.customerName') }}<input v-model="form.client_name" required :readonly="customerMode === 'existing'" name="client_name" class="input mt-1 read-only:bg-gray-50" maxlength="255" /></label>
            <label class="block text-sm">{{ t('projectCreate.company') }}<input v-model="form.client_company" :readonly="customerMode === 'existing'" name="client_company" class="input mt-1 read-only:bg-gray-50" maxlength="255" /></label>
            <label class="block text-sm">{{ t('projectCreate.phone') }}<input v-model="form.client_contact" required :readonly="customerMode === 'existing'" name="client_contact" class="input mt-1 read-only:bg-gray-50" maxlength="50" /></label>
            <label class="block text-sm">{{ t('projectCreate.email') }}<input v-model="form.client_email" type="email" :readonly="customerMode === 'existing'" name="client_email" class="input mt-1 read-only:bg-gray-50" maxlength="255" /></label>
            <label class="block text-sm sm:col-span-2">{{ t('projectCreate.customerAddress') }}<textarea v-model="form.client_address" required :readonly="customerMode === 'existing'" name="client_address" rows="2" class="input mt-1 read-only:bg-gray-50" maxlength="1000"></textarea></label>
          </div>
          <p class="text-xs text-gray-500">{{ t('projectCreate.customerHint') }}</p>
        </section>

        <section class="card p-6 space-y-4">
          <h2 class="text-lg font-semibold">{{ t('projectCreate.information') }}</h2>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block text-sm">{{ t('projectCreate.projectName') }}<input v-model="form.project_name" required name="project_name" class="input mt-1" maxlength="255" /></label>
            <label class="block text-sm">{{ t('projectCreate.salesPerson') }}<select v-model="form.sales_person_id" required name="sales_person_id" class="input mt-1"><option value="">{{ t('projectCreate.selectSales') }}</option><option v-for="person in salesPeople" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
            <label class="block text-sm sm:col-span-2">{{ t('projectCreate.projectAddress') }}<textarea v-model="form.project_location" required name="project_location" rows="2" class="input mt-1" maxlength="255"></textarea></label>
            <label class="block text-sm">{{ t('projectCreate.startDate') }}<input v-model="form.start_date" type="date" required name="start_date" class="input mt-1" /></label>
            <label class="block text-sm">{{ t('projectCreate.endDate') }}<input v-model="form.expected_end_date" type="date" :min="form.start_date" name="expected_end_date" class="input mt-1" /></label>
            <label class="block text-sm">{{ t('projectCreate.po') }}<input v-model="form.po_number" name="po_number" class="input mt-1" maxlength="100" /></label>
            <label class="block text-sm">{{ t('projectCreate.notes') }}<textarea v-model="form.description" name="description" class="input mt-1" rows="2" maxlength="10000"></textarea></label>
          </div>
          <p v-if="!salesPeople.length" class="text-sm text-amber-800">{{ t('projectCreate.noSales') }} <router-link to="/dashboard/sales-people" target="_blank" rel="noopener" class="underline">{{ t('projectCreate.manageSales') }}</router-link> <button type="button" @click="loadOptions" class="underline ml-2">{{ t('projectCreate.refreshOptions') }}</button></p>
        </section>

        <section v-if="isMsa" class="card p-6 space-y-4 border border-amber-200">
          <h2 class="text-lg font-semibold">{{ t('projectCreate.serviceSale') }}</h2>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block text-sm">{{ t('projectCreate.serviceName') }}<input v-model="form.service_name" required name="service_name" class="input mt-1" maxlength="255" /></label>
            <label class="block text-sm">{{ t('projectCreate.serviceFee') }}<input v-model.number="form.service_fee" required name="service_fee" type="number" min="0.01" step="0.01" max="9999999999.99" class="input mt-1" /></label>
          </div>
          <p class="text-sm text-amber-900">{{ t('projectCreate.msaHint') }}</p>
        </section>

        <section class="card p-6 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-semibold">{{ t(isMsa ? 'projectCreate.plannedItems' : 'projectCreate.items') }}</h2><button type="button" @click="addItem" class="btn-secondary">{{ t('projectCreate.addItem') }}</button></div>
          <div class="rounded-lg border border-indigo-100 bg-indigo-50 p-4 space-y-3">
            <div class="flex flex-wrap items-center gap-3"><label class="text-sm font-medium">{{ t('projectBoq.upload') }}<input type="file" accept=".xlsx,.xls" @change="importBoq" :disabled="importing" class="block mt-2 text-sm" data-testid="project-boq-upload" /></label><button type="button" @click="downloadBoqTemplate" class="btn-secondary">{{ t('projectBoq.template') }}</button></div>
            <p class="text-xs text-indigo-900">{{ t('projectBoq.hint') }}</p>
            <p v-if="importing" role="status" class="text-sm">{{ t('projectBoq.reading') }}</p>
            <p v-if="importError" role="alert" class="text-sm text-red-700">{{ importError }}</p>
            <p v-if="importSuccess" role="status" class="text-sm text-green-800">{{ importSuccess }}</p>
            <div v-if="boqPreview" class="space-y-3">
              <label v-if="boqSheets.length > 1" class="block text-sm">{{ t('projectBoq.sheet') }}<select v-model.number="boqSheetIndex" class="input mt-1"><option v-for="(sheet,index) in boqSheets" :key="sheet.name" :value="index">{{ sheet.name }}</option></select></label>
              <p class="text-sm font-semibold">{{ boqFileName }} · {{ boqPreview.name }} · {{ t('projectBoq.previewCount', { rows: boqPreview.lines.length, items: boqPreviewItems.length }) }}</p>
              <ul v-if="boqPreview.errors.length" role="alert" class="text-sm text-red-700"><li v-for="(issue,index) in boqPreview.errors.slice(0,20)" :key="index">{{ t('projectBoq.rowError', { row: issue.row, field: t(`projectBoq.${issue.field}`), message: t(`projectBoq.${issue.code}`) }) }}</li></ul>
              <div class="max-h-72 overflow-auto rounded-lg border bg-white"><table class="data-table w-full text-sm"><thead class="bg-gray-50"><tr><th class="p-2 text-left">{{ t('projectBoq.name') }}</th><th class="p-2">{{ t('projectBoq.unit') }}</th><th class="p-2">{{ t('projectBoq.quantity') }}</th><th class="p-2 text-right">{{ t('projectBoq.material') }}</th><th class="p-2 text-right">{{ t('projectBoq.service') }}</th><th class="p-2 text-right">{{ t('projectCreate.lineTotal') }}</th></tr></thead><tbody><tr v-for="line in boqPreview.lines" :key="line.row" class="border-t"><td class="p-2">{{ line.name }}</td><td class="p-2">{{ line.unit }}</td><td class="p-2">{{ line.quantity }}</td><td class="p-2 text-right whitespace-nowrap">{{ currency(line.material) }}</td><td class="p-2 text-right whitespace-nowrap">{{ currency(line.service) }}</td><td class="p-2 text-right whitespace-nowrap">{{ currency(line.quantity * (line.material + line.service)) }}</td></tr></tbody></table></div>
              <p class="text-right font-semibold">{{ t('projectBoq.total') }}: {{ currency(boqPreviewItems.reduce((sum,item) => sum + item.quantity * item.unit_price, 0)) }}</p>
              <p v-if="boqPreview.summaryTotal != null && Math.abs(boqPreview.summaryTotal - boqPreviewItems.reduce((sum,item) => sum + item.quantity * item.unit_price, 0)) > 0.01" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ t('projectBoq.totalMismatch', { source: currency(boqPreview.summaryTotal) }) }}</p>
              <p v-if="boqPreview.lines.some(line => line.material === 0 && line.service === 0)" class="text-sm text-amber-800">{{ t('projectBoq.zeroPrice') }}</p>
              <div class="flex gap-3"><button type="button" @click="applyBoq" :disabled="!!boqPreview.errors.length" class="btn-primary disabled:opacity-40" data-testid="apply-project-boq">{{ t('projectBoq.apply') }}</button><button type="button" @click="boqSheets = []" class="btn-secondary">{{ t('common.cancel') }}</button></div>
            </div>
          </div>
          <datalist id="project-service-units">
            <option value="Jasa"></option>
            <option value="Lot"></option>
            <option value="Paket"></option>
            <option value="Titik"></option>
            <option value="Hari"></option>
            <option value="Bulan"></option>
          </datalist>
          <div v-for="(item, index) in form.items" :key="item.key" class="rounded-xl border border-gray-200 p-4 space-y-3">
            <div class="flex justify-between gap-3"><strong class="text-sm">{{ t('projectCreate.item') }} {{ index + 1 }}</strong><button type="button" @click="form.items.splice(index, 1)" class="text-sm text-red-600">{{ t('projectCreate.remove') }}</button></div>
            <label class="block text-sm">{{ t('projectCreate.searchProduct') }}<input v-model="item.productSearch" @input="searchProducts(item)" type="search" class="input mt-1" /></label>
            <p v-if="item.productError" role="alert" class="text-sm text-red-700">{{ item.productError }}</p>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
              <label class="flex gap-2 items-center text-sm"><input v-model="item.isService" type="checkbox" @change="toggleItemMode(item, 'service')" /> {{ t('projectService.choose') }}</label>
              <label class="flex gap-2 items-center text-sm"><input v-model="item.manual" type="checkbox" @change="toggleItemMode(item, 'manual')" /> {{ t('projectManual.choose') }}</label>
              <label v-if="!item.manual && !item.isService" class="flex gap-2 items-center text-sm"><input v-model="item.isNew" type="checkbox" @change="toggleItemMode(item, 'new')" /> {{ t('projectCreate.addNewProduct') }}</label>
            </div>
            <div v-if="item.isService" class="grid sm:grid-cols-3 gap-3 rounded-lg bg-indigo-50 p-3 border border-indigo-100">
              <label class="text-sm">{{ t('projectService.name') }}<input v-model="item.service_item.name" :name="`service_name_${index}`" :placeholder="t('projectService.placeholder')" required maxlength="255" class="input mt-1 bg-white" /></label>
              <label class="text-sm">{{ t('projectShipping.unit') }}<input v-model="item.service_item.unit" :name="`service_unit_${index}`" list="project-service-units" required maxlength="50" class="input mt-1 bg-white" /></label>
              <label class="text-sm">{{ t('projectService.price') }}<input v-model.number="item.service_unit_price" type="number" min="0" step="0.01" max="9999999999.99" required class="input mt-1 bg-white" /></label>
              <p class="sm:col-span-3 text-xs text-indigo-900">{{ t('projectService.help') }}</p>
            </div>
            <div v-else-if="item.manual" class="grid sm:grid-cols-2 gap-3 rounded-lg bg-blue-50 p-3">
              <label class="text-sm">{{ t('projectManual.itemName') }}<input v-model="item.manual_item.name" :name="`manual_name_${index}`" required maxlength="255" class="input mt-1 bg-white" /></label>
              <label class="text-sm">{{ t('projectShipping.unit') }}<input v-model="item.manual_item.unit" :name="`manual_unit_${index}`" required maxlength="50" class="input mt-1 bg-white" /></label>
              <p class="sm:col-span-2 text-xs text-blue-900">{{ t('projectManual.help') }}</p>
            </div>
            <div v-if="item.isNew" class="grid sm:grid-cols-2 gap-3 rounded-lg bg-cyan-50 p-3">
              <label class="block text-sm">{{ t('projectCreate.productName') }}<input v-model="item.new_product.title" required class="input mt-1" maxlength="255" /></label>
              <label class="block text-sm">SKU<input v-model="item.new_product.sku" class="input mt-1" maxlength="100" :placeholder="t('projectCreate.autoSku')" /></label>
              <label class="block text-sm">{{ t('projectCreate.category') }}<input v-model="item.new_product.category" class="input mt-1" maxlength="100" /></label>
              <label class="block text-sm">{{ t('projectCreate.brand') }}<input v-model="item.new_product.brand" class="input mt-1" maxlength="100" /></label>
              <p class="sm:col-span-2 text-xs text-cyan-900">{{ t('projectCreate.zeroStock') }}</p>
            </div>
            <label v-if="!item.manual && !item.isNew && (!item.isService || item.product_id)" class="block text-sm">{{ t('projectCreate.product') }}<select v-model="item.product_id" @change="selectProduct(item)" :required="!item.isService" class="input mt-1"><option value="">{{ t('projectCreate.selectProduct') }}</option><option v-for="product in productOptions(item)" :key="product.id" :value="product.id">{{ product.title }}{{ product.sku ? ` — ${product.sku}` : '' }} ({{ t('projectCreate.stock') }}: {{ product.stock || 0 }})</option></select></label>
            <div class="grid sm:grid-cols-4 gap-3">
              <label class="block text-sm">{{ t('projectCreate.quantity') }}<input v-model.number="item.quantity" type="number" required min="1" max="1000000" step="1" class="input mt-1" /></label>
              <label v-if="item.manual || item.product_id || item.isNew" class="block text-sm">{{ t('projectCreate.unitPrice') }}<input v-model.number="item.unit_price" type="number" required min="0" step="0.01" max="9999999999.99" class="input mt-1" /></label>
              <div class="text-sm">{{ t('projectCreate.lineTotal') }}<p class="mt-3 font-semibold">{{ currency(item.quantity * (Number(item.unit_price || 0) + Number(item.isService ? item.service_unit_price || 0 : 0))) }}</p></div>
            </div>
          </div>
          <p v-if="!form.items.length" class="text-sm text-gray-500">{{ t(isMsa ? 'projectCreate.noPlannedItems' : 'projectCreate.requireItem') }}</p>
          <div v-if="form.type !== 'invest'" class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-100 pt-4 text-sm">
            <label class="flex flex-wrap items-center gap-2 font-medium text-gray-700">
              <span>{{ t('projectCreate.tax') }}</span>
              <select v-model="form.tax_type" name="tax_type" class="input w-56 text-sm py-1.5">
                <option value="">{{ t('projectCreate.noTax') }}</option>
                <option v-for="tax in taxRates" :key="tax.id" :value="tax.code">{{ tax.name }} ({{ Number(tax.rate) }}%)</option>
              </select>
            </label>
          </div>
          <div class="text-right text-sm space-y-1.5">
            <p>{{ t(hasServiceItems ? 'projectService.totalItemsAndServices' : 'projectCreate.goodsTotal') }}: <strong>{{ currency(goodsTotal) }}</strong></p>
            <template v-if="form.type !== 'invest'">
              <p v-if="selectedTaxRate > 0" class="text-amber-700">{{ selectedTaxLabel }} ({{ selectedTaxRate }}%): <strong>+ {{ currency(taxAmount) }}</strong></p>
              <p class="text-base">{{ t('projectCreate.saleTotal') }}: <strong class="text-indigo-700">{{ currency(saleGrandTotal) }}</strong></p>
            </template>
          </div>
        </section>
        <div v-if="error" role="alert" class="rounded-xl bg-red-50 p-4 text-red-700"><p>{{ error }}</p><ul v-if="fieldErrors.length" class="mt-2 list-disc pl-5 text-sm"><li v-for="message in fieldErrors" :key="message">{{ message }}</li></ul></div>
        <div class="flex flex-wrap justify-end gap-3"><router-link :to="{ name: 'ProjectInvestments' }" class="btn-secondary">{{ t('common.cancel') }}</router-link><button type="submit" class="btn-primary" :disabled="saving || (!isMsa && !form.items.length)">{{ t(saving ? 'projectCreate.saving' : 'projectCreate.save') }}</button></div>
      </fieldset>
    </form>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '../../stores/auth';
import api from '../../services/api';
import { projectTypes, projectTypeKey } from '../../utils/projectTypes';
import { uiLocale } from '../../utils/uiText';

const { t } = useI18n(), router = useRouter(), auth = useAuthStore();
const canManage = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const loading = ref(true), saving = ref(false), loadError = ref(''), error = ref(''), fieldErrors = ref([]);
const customers = ref([]), salesPeople = ref([]), products = ref([]), selectedProducts = ref([]), taxRates = ref([]);
const customerMode = ref('existing'), customerSearch = ref('');
const importing = ref(false), importError = ref(''), importSuccess = ref(''), boqFileName = ref('');
const boqSheets = ref([]), boqSheetIndex = ref(0);
const boqPreview = computed(() => boqSheets.value[boqSheetIndex.value] || null);
const boqPreviewItems = computed(() => boqPreview.value?.items || []);
async function importBoq(event) {
  const file = event.target.files?.[0];
  if (!file) return;
  importing.value = true; importError.value = ''; importSuccess.value = ''; boqSheets.value = [];
  try {
    if (!/\.(xlsx|xls)$/i.test(file.name) || file.size > 10 * 1024 * 1024) throw new Error('invalidFile');
    const { readProjectBoq, projectBoqItems } = await import('../../utils/projectBoqWorkbook');
    boqSheets.value = readProjectBoq(await file.arrayBuffer()).map(sheet => ({ ...sheet, items: projectBoqItems(sheet.lines) }));
    boqSheetIndex.value = 0; boqFileName.value = file.name;
  } catch (failure) {
    const code = ['invalidFile','invalidHeader','tooLarge'].includes(failure.message) ? failure.message : 'invalidFile';
    importError.value = t(`projectBoq.${code}`);
  } finally { importing.value = false; event.target.value = ''; }
}
async function downloadBoqTemplate() {
  try { const { downloadProjectBoqTemplate } = await import('../../utils/projectBoqWorkbook'); downloadProjectBoqTemplate(); }
  catch { importError.value = t('projectBoq.invalidFile'); }
}
function applyBoq() {
  if (!boqPreview.value || boqPreview.value.errors.length) return;
  const existing = form.value.items.filter(item => item.isNew || item.manual || item.isService || item.product_id || Number(item.unit_price) !== 0 || Number(item.service_unit_price) !== 0 || Number(item.quantity) !== 1);
  if (existing.length + boqPreviewItems.value.length > 2000) { importError.value = t('projectBoq.tooManyItems'); return; }
const grouped = new Map();
  for (const line of boqPreviewItems.value) {
    const key = `${line.name}::${line.unit}::${line.quantity}`;
    const row = grouped.get(key) || {name: line.name, unit: line.unit, quantity: line.quantity, material: 0, service: 0};
    row[line.kind] += Number(line.unit_price || 0);
    grouped.set(key, row);
  }
  const imported = [...grouped.values()].map(line => ({ ...makeItem(), manual: line.material > 0, isService: line.service > 0,
    manual_item: {name: line.name, unit: line.unit}, service_item: {name: line.name, unit: line.unit}, quantity: line.quantity, unit_price: line.material, service_unit_price: line.service }));
  form.value.items = [...existing, ...imported];
  importSuccess.value = t('projectBoq.success', { count: imported.length }); boqSheets.value = []; importError.value = '';
}
let itemKey = 0;
const productSearchTimers = new Map();
const makeItem = () => ({key: ++itemKey, productSearch: '', productResults: null, productError: '', productRequest: 0, isNew: false, manual: false, isService: false, manual_item: {name: '', unit: 'pcs'}, service_item: {name: '', unit: 'Jasa'}, product_id: '', quantity: 1, unit_price: 0, service_unit_price: 0, new_product: {title: '', sku: '', category: '', brand: ''}});
const toggleItemMode = (item, mode) => {
  if (mode === 'service' && item.isService) item.isNew = false;
  if (mode === 'manual' && item.manual) { item.isNew = false; item.product_id = ''; }
  if (mode === 'new' && item.isNew) { item.manual = false; item.isService = false; item.product_id = ''; }
};
const form = ref({type: 'installation', customer_id: '', client_name: '', client_company: '', client_contact: '', client_email: '', client_address: '',
  sales_person_id: '', project_name: '', project_location: '', start_date: new Date().toLocaleDateString('en-CA'), expected_end_date: '', po_number: '', description: '',
  tax_type: '', service_name: '', service_fee: '', items: [makeItem()]});
const isMsa = computed(() => form.value.type === 'maintenance_service');
const hasServiceItems = computed(() => form.value.items.some(item => item.isService));
const matchingCustomers = computed(() => customers.value.filter(customer => customer.id === Number(form.value.customer_id) ||
  `${customer.name} ${customer.company || ''} ${customer.phone || ''} ${customer.email || ''}`.toLowerCase().includes(customerSearch.value.toLowerCase())));
const productOptions = item => [...new Map([
  ...(item.productResults ?? products.value),
  ...[...products.value, ...selectedProducts.value].filter(product => product.id === Number(item.product_id)),
].map(product => [product.id, product])).values()];
const goodsTotal = computed(() => form.value.items.reduce((sum, item) => sum + Number(item.quantity || 0) * (Number(item.unit_price || 0) + Number(item.isService ? item.service_unit_price || 0 : 0)), 0));
const saleSubtotal = computed(() => isMsa.value ? Number(form.value.service_fee || 0) : goodsTotal.value);
const selectedTax = computed(() => taxRates.value.find(tax => tax.code === form.value.tax_type) || null);
const selectedTaxRate = computed(() => Number(selectedTax.value?.rate || 0));
const selectedTaxLabel = computed(() => selectedTax.value?.name || String(form.value.tax_type || '').toUpperCase());
const taxAmount = computed(() => Math.round(saleSubtotal.value * selectedTaxRate.value) / 100);
const saleGrandTotal = computed(() => saleSubtotal.value + taxAmount.value);
const currency = value => new Intl.NumberFormat(uiLocale(), {style: 'currency', currency: 'IDR'}).format(Number(value || 0));
const fillCustomer = () => {
  const customer = customers.value.find(row => row.id === Number(form.value.customer_id));
  for (const [field, source] of Object.entries({client_name: 'name', client_company: 'company', client_contact: 'phone', client_email: 'email', client_address: 'address'})) form.value[field] = customer?.[source] || '';
};
watch(customerMode, () => { form.value.customer_id = ''; fillCustomer(); });
const addItem = () => { if (form.value.items.length < 2000) form.value.items.push(makeItem()); };
const selectProduct = item => {
  const product = productOptions(item).find(row => row.id === Number(item.product_id));
  if (product) { item.unit_price = Number(product.price || 0); selectedProducts.value.push(product); }
};
const searchProducts = item => {
  clearTimeout(productSearchTimers.get(item.key));
  const requestId = ++item.productRequest;
  item.productError = '';
  productSearchTimers.set(item.key, setTimeout(async () => {
    productSearchTimers.delete(item.key);
    try {
      const response = await api.get('/products', {params: {search: item.productSearch, per_page: 100}});
      if (requestId === item.productRequest) item.productResults = response.data.data;
    } catch { if (requestId === item.productRequest) item.productError = t('projectCreate.loadError'); }
  }, 300));
};
onBeforeUnmount(() => { productSearchTimers.forEach(timer => clearTimeout(timer)); });
const loadOptions = async () => {
  loading.value = true; loadError.value = '';
  try {
    const [clientResponse, salesResponse, productResponse, taxResponse] = await Promise.all([
      api.get('/customers', {params: {all: true}}), api.get('/sales-people'), api.get('/products', {params: {per_page: 100}}), api.get('/tax-rates/active'),
    ]);
    customers.value = clientResponse.data;
    salesPeople.value = salesResponse.data.filter(person => person.active);
    products.value = productResponse.data.data;
    taxRates.value = taxResponse.data || [];
  } catch { loadError.value = t('projectCreate.loadError'); }
  finally { loading.value = false; }
};
const submit = async () => {
  if (saving.value || importing.value) return;
  saving.value = true; error.value = ''; fieldErrors.value = [];
  try {
    const payload = {...form.value, customer_id: customerMode.value === 'existing' ? form.value.customer_id : null,
      tax_type: form.value.type !== 'invest' ? (form.value.tax_type || null) : null,
      items: form.value.items.flatMap(item => {
        const rows = [];
        if (item.manual || item.isNew || item.product_id) rows.push({quantity: item.quantity, unit_price: item.unit_price,
          ...(item.manual ? {manual_item: {...item.manual_item}} : item.isNew ? {new_product: {...item.new_product, sku: item.new_product.sku.trim() || null}} : {product_id: item.product_id})});
        if (item.isService) rows.push({quantity: item.quantity, unit_price: item.service_unit_price, service_item: {...item.service_item}});
        return rows;
      })};
    if (!isMsa.value) { delete payload.service_name; delete payload.service_fee; }
    const response = await api.post('/project-investments', payload);
    await router.push({name: 'ProjectInvestmentDetail', params: {id: response.data.id}});
  } catch (failure) {
    error.value = failure.response?.data?.message || t('projectCreate.saveError');
    fieldErrors.value = [...new Set(Object.values(failure.response?.data?.errors || {}).flat())];
  } finally { saving.value = false; }
};
onMounted(() => { if (canManage.value) loadOptions(); else loading.value = false; });
</script>
