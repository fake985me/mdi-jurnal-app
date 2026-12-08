<template>
  <div class="space-y-5">
    <router-link :to="{ name: 'ProjectInvestments' }" class="text-indigo-600">{{ $t('projectsPage.back') }}</router-link>
    <p v-if="loading" class="card p-8">{{ $t('ui.loadingProjects') }}</p>
    <template v-else-if="project">
      <div class="card p-6 flex flex-wrap items-start justify-between gap-6">
        <div>
          <h2 class="text-2xl font-bold">{{ project.project_name }}</h2>
          <p class="text-sm text-gray-500">{{ project.project_code }} · {{ $label(project.status) }}</p>
          <p class="mt-3">{{ project.client_name }} · {{ project.client_contact || '-' }}</p>
          <p class="text-sm text-gray-500">{{ project.project_location || '-' }} · {{ project.warehouse?.name || $t('ui.warehouseUnavailable') }}</p>
          <p class="mt-2 font-medium">{{ $t('ui.itemAndMaterialValue') }} {{ currency(project.total_value) }}</p>
        </div>
        <div v-if="project.sale" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-sm space-y-2 min-w-[270px] flex-1 max-w-md">
          <div class="flex items-center justify-between gap-3">
            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $t('sales.invoice') }}</span>
            <span class="font-semibold text-slate-900">{{ project.sale.invoice_number }}</span>
          </div>
          <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600">{{ $t('sales.subtotal') }}</span>
            <span class="font-medium text-slate-900">{{ currency(project.sale.subtotal || project.sale.total_amount) }}</span>
          </div>
          <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600">{{ $t('sales.tax') }}</span>
            <span v-if="project.sale.tax_type" class="font-medium text-amber-700">{{ saleTaxName(project.sale.tax_type) }} ({{ Number(project.sale.tax_rate) }}%) · +{{ currency(project.sale.tax_amount) }}</span>
            <span v-else class="text-slate-400">{{ $t('projectCreate.noTax') }}</span>
          </div>
          <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-2 font-bold">
            <span class="text-slate-800">{{ $t('sales.grandTotal') }}</span>
            <span class="text-indigo-700 text-base">{{ currency(project.sale.grand_total || project.sale.total_amount) }}</span>
          </div>
          <form v-if="canEditTax" @submit.prevent="saveProjectTax" class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-200">
            <select v-model="selectedTaxType" :aria-label="$t('projectCreate.tax')" :disabled="savingTax" class="input flex-1 text-xs py-1.5 bg-white">
              <option value="">{{ $t('projectCreate.noTax') }}</option>
              <option v-for="tax in taxRates" :key="tax.id" :value="tax.code">{{ tax.name }} ({{ Number(tax.rate) }}%)</option>
            </select>
            <button type="submit" :disabled="savingTax || selectedTaxType === (project.sale.tax_type || '')" class="btn-primary text-xs py-1.5 px-3 disabled:opacity-40">
              {{ savingTax ? $t('sales.saving') : $t('projectCreate.saveTax') }}
            </button>
          </form>
        </div>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <router-link v-if="['installation', 'design_build'].includes(project.type)" :to="{ name: 'ProjectInstallation', params: { id: project.id } }" class="btn-primary">{{ $t('installation.title') }}</router-link>
        <span :class="projectTypeBadge(project.type)" class="px-3 py-1 rounded-full text-sm">{{ $t(projectTypeKey(project.type)) }}</span>
        <ProjectLifecycleActions :project="project" @refresh="refreshProject" />
      </div>
      <div v-if="project.legacy_transfers?.length" class="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
        <p class="font-semibold">{{ $t('projectShipping.legacyReview') }}</p>
        <p v-for="transfer in project.legacy_transfers" :key="transfer.id">{{ transfer.transfer_code }} / {{ transfer.product?.title }} x {{ transfer.quantity }} / {{ $label(transfer.status) }}</p>
      </div>
      <p v-if="success" class="rounded-lg bg-green-50 p-4 text-green-700">{{ $ui(success) }}</p>
      <ProjectFinancialHistory :project-id="project.id" />
      <ProjectManagementTabs ref="managementTabs" :project="project" @refresh="refreshProject">
        <template #items>
      <router-link to="/dashboard/deliveries" class="block mb-3 text-sm text-indigo-600">{{ $t('projectShipping.manualHint') }}</router-link>
      <div class="table-wrapper">
        <div class="card-header flex items-center justify-between gap-3"><span class="font-semibold">{{ $t('ui.projectItems') }}</span><button v-if="canManage" @click="openForm('add')" class="btn-primary">{{ $t('ui.addItem') }}</button></div>
        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-4 text-left">{{ $t('sales.product') }}</th><th class="p-4 text-left">{{ $t('ui.activeSerialNumber') }}</th><th class="p-4 text-right">{{ $t('sales.quantity') }}</th><th class="p-4 text-right">{{ $t('ui.value') }}</th><th class="p-4 text-left">{{ $t('ui.source') }}</th><th class="p-4 text-right">{{ $t('sales.actions') }}</th></tr></thead>
          <tbody class="divide-y bg-white"><tr v-for="item in project.item_register || project.items" :key="item.register_key || item.id"><td class="p-4"><span class="font-medium">{{ item.product?.title || item.description || $t('ui.productDeleted') }}</span><span v-if="item.source_type === 'service'" class="ml-2 inline-block rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700">{{ $t('projectService.badge') }}</span><p class="text-xs text-gray-500">{{ item.notes }}</p><router-link v-for="transfer in item.transfers" :key="transfer.id" to="/dashboard/deliveries" class="block text-xs text-indigo-600">{{ transfer.transfer_code }} ? {{ $label(transfer.status) }}</router-link></td><td class="p-4"><template v-if="item.serial_numbers?.length"><div :class="expandedSerials[item.register_key || item.id] ? 'max-h-44 overflow-y-auto pr-1 space-y-0.5' : 'space-y-0.5'"><p v-for="sn in (expandedSerials[item.register_key || item.id] ? item.serial_numbers : item.serial_numbers.slice(0, 3))" :key="sn" class="font-mono text-xs">{{ sn }}</p></div><button v-if="item.serial_numbers.length > 3" type="button" @click="toggleSerials(item.register_key || item.id)" class="mt-1 text-xs font-medium text-indigo-600 hover:underline">{{ expandedSerials[item.register_key || item.id] ? $t('ui.hide') : `+${item.serial_numbers.length - 3} SN (${item.serial_numbers.length} total)` }}</button></template><span v-else-if="!['material', 'service'].includes(item.source_type)" class="text-gray-400">{{ $t('ui.serialNumberNotRecorded') }}</span><span v-else-if="item.source_type === 'service'" class="text-xs text-gray-400">—</span></td><td class="p-4 text-right">{{ item.quantity }} {{ item.unit }}</td><td class="p-4 text-right">{{ currency(item.total_price) }}<p class="text-xs text-gray-500">{{ $t('projectShipping.unitPrice') }}: {{ currency(item.unit_price) }}</p></td><td class="p-4">{{ item.source_type === 'service' ? $t('projectService.source') : item.source_type === 'material' ? $t('projectManual.source') : item.returned_item_id ? $t('ui.rmaStockValueRp0') : $t('ui.regularStock2') }}</td><td class="p-4 text-right space-x-3"><template v-if="canManage"><button @click="openForm('valuation', item)" class="text-indigo-600">{{ $t('projectShipping.editPrice') }}</button><button v-if="['material', 'service'].includes(item.source_type)" @click="managementTabs?.openMaterials()" class="text-indigo-600">{{ $t(item.source_type === 'service' ? 'projectService.manage' : 'projectManual.manage') }}</button><button v-else-if="!item.serial_numbers?.length" @click="openForm('serials', item)" class="text-indigo-600">{{ $t('ui.recordInitialSerialNumbers') }}</button><button v-else @click="openForm('replace', item)" class="text-amber-600">{{ $t('ui.replaceItem') }}</button></template></td></tr><tr v-if="!(project.item_register || project.items)?.length"><td colspan="6" class="p-6 text-center text-gray-500">{{ $t('ui.noItemsYet') }}</td></tr></tbody>
        </table></div>
      </div>
        </template>
        <template #history>
      <div class="table-wrapper"><div class="card-header font-semibold">{{ $t('ui.additionReplacementHistory') }}</div><div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-4 text-left">{{ $t('sales.date') }}</th><th class="p-4 text-left">{{ $t('sales.actions') }}</th><th class="p-4 text-left">{{ $t('ui.previousSerialNumber') }}</th><th class="p-4 text-left">{{ $t('ui.newSerialNumber') }}</th><th class="p-4 text-left">{{ $t('projectInvestment.progress.notes') }}</th></tr></thead><tbody class="divide-y bg-white"><tr v-for="change in changes" :key="change.id"><td class="p-4">{{ new Date(change.created_at).toLocaleString($t('ui.enUs')) }}</td><td class="p-4">{{ { shipment_correction: $t('projectShipping.correction'), shipment: $t('projectShipping.shipment'), valuation: $t('projectShipping.valuation'), add: $t('ui.addItem2'), replace: $t('ui.replaceItem2'), msa_replace: $t('ui.replaceViaMsa'), serials: $t('ui.recordInitialSerialNumbers2') }[change.type] || change.type }} · {{ change.quantity }} {{ $t('ui.units2') }}</td><td class="p-4 font-mono text-xs">{{ change.old_serial_numbers?.join(', ') || '-' }}</td><td class="p-4 font-mono text-xs">{{ change.new_serial_numbers?.join(', ') || '-' }}</td><td class="p-4">{{ change.notes || '-' }}<p v-if="change.details" class="text-xs text-gray-500">{{ change.details.product }} ? {{ currency(change.details.total_price ?? change.details.after?.total_price) }}</p></td></tr><tr v-if="!changes.length"><td colspan="5" class="p-6 text-center text-gray-500">{{ $t('ui.noChangesYet') }}</td></tr></tbody></table></div></div>
        </template>
      </ProjectManagementTabs>
    </template>
    <p v-if="error && !mode" class="p-4 text-red-700">{{ $ui(error) }}</p>
    <div v-if="mode" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <form @submit.prevent="save" class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-xl bg-white p-6 space-y-4">
        <h3 class="text-lg font-bold">{{ { add: $t('ui.addProjectItem'), replace: $t('ui.projectItemReplacement'), serials: $t('ui.recordInitialSerialNumbers'), valuation: $t('projectShipping.editPrice') }[mode] }}</h3>
        <template v-if="mode === 'add'">
          <div><label class="block mb-1 text-sm">{{ $t('ui.itemSource') }}</label><select v-model="source" class="input" @change="form.returned_item_id = ''; form.unit_price = source === 'rma' ? 0 : null; form.unit = source === 'service' ? 'Jasa' : 'pcs'"><option value="regular">{{ $t('ui.regularStock2') }}</option><option value="manual">{{ $t('projectManual.source') }}</option><option value="service">{{ $t('projectService.source') }}</option><option value="rma">{{ $t('ui.usableRmaStockRp0') }}</option></select></div>
          <div v-if="source === 'regular'"><label class="block mb-1 text-sm">{{ $t('sales.product') }}</label><select v-model="form.product_id" @change="selectProduct" required class="input"><option value="">{{ $t('ui.selectProduct2') }}</option><option v-for="product in products" :key="product.id" :value="product.id">{{ product.title }}</option></select></div>
          <div v-else-if="source === 'rma'"><label class="block mb-1 text-sm">{{ $t('ui.rmaStockItems') }}</label><select v-model="form.returned_item_id" @change="selectRecovered" required class="input"><option value="">{{ $t('ui.selectItem') }}</option><option v-for="item in recovered" :key="item.id" :value="item.id">{{ item.product?.title }} · {{ item.serial_number || $t('ui.noSerialNumber') }} · {{ $label(item.condition) }} {{ $t('ui.available2') }} {{ item.available_quantity }}</option></select><p v-if="selectedRecovered" class="mt-1 text-xs text-amber-700">{{ $t('ui.condition3') }} {{ $label(selectedRecovered.condition) }}. {{ selectedRecovered.notes }}</p></div>
          <div v-if="['manual', 'service'].includes(source)" class="space-y-3">
            <label class="block text-sm">{{ $t(source === 'service' ? 'projectService.name' : 'projectManual.itemName') }}<input v-model="form.name" name="manual_name" :placeholder="source === 'service' ? $t('projectService.placeholder') : ''" required maxlength="255" class="input mt-1" /></label>
            <label class="block text-sm">{{ $t('projectShipping.unit') }}<input v-model="form.unit" name="manual_unit" required maxlength="50" class="input mt-1" /></label>
            <p class="text-xs" :class="source === 'service' ? 'text-indigo-700' : 'text-blue-700'">{{ $t(source === 'service' ? 'projectService.help' : 'projectManual.help') }}</p>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"><div><label class="block mb-1 text-sm">{{ $t('sales.quantity') }}</label><input v-model.number="form.quantity" type="number" min="1" :max="source === 'rma' ? selectedRecovered?.available_quantity : undefined" required class="input" /></div><div><label class="block mb-1 text-sm">{{ $t('ui.valuePerUnit') }}</label><input v-model.number="form.unit_price" type="number" min="0" step="0.01" :disabled="source === 'rma'" required class="input" /></div></div>
        </template>
        <div v-else-if="mode === 'valuation'"><label class="block text-sm">{{ $t('projectShipping.unitPrice') }}</label><input v-model.number="form.unit_price" type="number" min="0" step="0.01" required :disabled="!!selectedItem?.returned_item_id" class="input" /></div>
        <p v-else>{{ selectedItem?.product?.title }} · {{ selectedItem?.quantity }} {{ $t('ui.units2') }}</p>
        <div v-if="mode === 'replace'"><label class="block mb-1 text-sm">{{ $t('ui.damagedReturnedItemSerialNumber') }}</label><textarea v-model="oldSerials" rows="3" required class="input" :placeholder="$t('ui.oneSerialNumberPerLine')"></textarea></div>
        <div v-if="mode !== 'valuation' && (!['rma', 'manual', 'service'].includes(source) || mode !== 'add')"><label class="block mb-1 text-sm">{{ mode === 'replace' ? $t('ui.replacementSerialNumber') : $t('ui.itemSerialNumbersOnePerUnit') }}</label><textarea v-model="newSerials" rows="3" :required="mode !== 'add'" class="input" :placeholder="$t('ui.oneSerialNumberPerLine')"></textarea></div>
        <div><label class="block mb-1 text-sm">{{ $t('ui.notesReason') }}</label><textarea v-model="form.notes" rows="3" :required="mode === 'replace'" maxlength="5000" class="input"></textarea></div>
        <p v-if="mode === 'replace'" class="text-xs text-gray-500">{{ $t('ui.unitRusakMasukDefectiveItemsUnitPenggantiDiambilDariStokRegulerDanSnProyek') }}</p>
        <p v-if="error" class="text-red-700 text-sm">{{ $ui(error) }}</p>
        <div class="flex justify-end gap-2"><button type="button" @click="mode = ''" :disabled="saving" class="btn-secondary">{{ $t('common.cancel') }}</button><button :disabled="saving" class="btn-primary">{{ saving ? $t('sales.saving') : $t('common.save') }}</button></div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { uiText, uiLocale } from '../../utils/uiText';

import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../services/api';
import { useAuthStore } from '../../stores/auth';
import ProjectManagementTabs from '../../components/ProjectManagementTabs.vue';
import ProjectLifecycleActions from '../../components/ProjectLifecycleActions.vue';
import ProjectFinancialHistory from '../../components/ProjectFinancialHistory.vue';
import { projectTypeKey, projectTypeBadge } from '../../utils/projectTypes';
const route = useRoute(), auth = useAuthStore();
const managementTabs = ref(null);
const project = ref(null), changes = ref([]), products = ref([]), recovered = ref([]), taxRates = ref([]);
const loading = ref(true), saving = ref(false), savingTax = ref(false), error = ref(''), success = ref(''), mode = ref('');
const selectedTaxType = ref(''), expandedSerials = ref({});
const toggleSerials = key => { expandedSerials.value = { ...expandedSerials.value, [key]: !expandedSerials.value[key] }; };
const selectedItem = ref(null), source = ref('regular'), oldSerials = ref(''), newSerials = ref('');
const form = ref({ product_id: '', quantity: 1, unit_price: null, notes: '', name: '', unit: 'pcs', returned_item_id: '' });
const canManage = computed(() => ['approved', 'active'].includes(project.value?.status) && auth.user?.role !== 'viewer');
const canEditTax = computed(() => auth.user?.role !== 'viewer' && project.value?.sale && project.value.sale.status !== 'cancelled' && !['completed', 'cancelled'].includes(project.value?.status));
const saleTaxName = code => taxRates.value.find(t => t.code === code)?.name || ({ ppn: 'PPN', pph23: 'PPh 23' }[code] || String(code || '').toUpperCase());
const selectedRecovered = computed(() => recovered.value.find(item => item.id === Number(form.value.returned_item_id)));
const currency = amount => new Intl.NumberFormat(uiLocale(), { style: 'currency', currency: 'IDR' }).format(Number(amount || 0));
const split = value => value.split(/[\n,]+/).map(sn => sn.trim()).filter(Boolean);
const load = async () => {
  const [response, details] = await Promise.all([
    api.get(`/project-investments/${route.params.id}/items-detail`),
    api.get(`/project-investments/${route.params.id}`),
  ]);
  project.value = details.data; changes.value = response.data.changes;
  selectedTaxType.value = details.data?.sale?.tax_type || '';
  recovered.value = (await api.get('/stock/rma-inventory')).data;
};
const saveProjectTax = async () => {
  if (savingTax.value) return;
  savingTax.value = true; error.value = ''; success.value = '';
  try {
    const response = await api.put(`/project-investments/${route.params.id}/tax`, { tax_type: selectedTaxType.value || null });
    project.value = response.data;
    selectedTaxType.value = response.data?.sale?.tax_type || '';
    success.value = uiText("Pajak penjualan proyek berhasil diperbarui.");
  } catch (err) {
    error.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText("Gagal memperbarui pajak proyek.");
  } finally {
    savingTax.value = false;
  }
};
const refreshProject = async () => {
  try { await load(); error.value = ''; }
  catch (err) { error.value = err.response?.data?.message || uiText("Gagal memperbarui detail proyek."); }
};
onMounted(async () => {
  try {
    await load();
    const [productResponse, taxResponse] = await Promise.all([
      api.get('/products', { params: { per_page: 1000 } }),
      api.get('/tax-rates/active'),
    ]);
    products.value = productResponse.data.data || productResponse.data;
    taxRates.value = taxResponse.data || [];
  }
  catch (err) { error.value = err.response?.data?.message || uiText("Gagal memuat detail proyek."); }
  finally { loading.value = false; }
});
const openForm = (action, item = null) => {
  mode.value = action; selectedItem.value = item; source.value = 'regular'; oldSerials.value = ''; newSerials.value = ''; error.value = ''; success.value = '';
  form.value = { product_id: item?.product_id || '', quantity: 1, unit_price: item?.unit_price ?? null, notes: '', name: '', unit: 'pcs', returned_item_id: '' };
};
const selectProduct = () => { const product = products.value.find(p => p.id === Number(form.value.product_id)); form.value.unit_price = Number(product?.price ?? product?.sell_price ?? 0); };
const selectRecovered = () => { form.value.product_id = selectedRecovered.value?.product_id || ''; form.value.quantity = 1; form.value.unit_price = 0; };
const save = async () => {
  saving.value = true; error.value = '';
  try {
    const base = `/project-investments/${route.params.id}/items`;
    if (mode.value === 'add' && ['manual', 'service'].includes(source.value)) await api.post(`/project-investments/${route.params.id}/materials`, { name: form.value.name, unit: form.value.unit, is_service: source.value === 'service', quantity_planned: form.value.quantity, unit_price: form.value.unit_price, notes: form.value.notes });
    else if (mode.value === 'add') await api.post(base, { ...form.value, returned_item_id: source.value === 'rma' ? form.value.returned_item_id : null, serial_numbers: source.value === 'rma' ? [] : split(newSerials.value) });
    else if (mode.value === 'valuation' && ['material', 'service'].includes(selectedItem.value.source_type)) await api.put(`/project-materials/${selectedItem.value.project_material_id}`, { unit_price: form.value.unit_price, notes: form.value.notes });
    else if (mode.value === 'valuation') await api.put(`${base}/${selectedItem.value.id}/valuation`, { unit_price: form.value.unit_price, notes: form.value.notes });
    else if (mode.value === 'serials') await api.post(`${base}/${selectedItem.value.id}/serials`, { serial_numbers: split(newSerials.value) });
    else await api.post(`${base}/${selectedItem.value.id}/replace`, { old_serial_numbers: split(oldSerials.value), new_serial_numbers: split(newSerials.value), notes: form.value.notes });
    mode.value = ''; success.value = uiText("Perubahan barang proyek berhasil disimpan."); await load();
  } catch (err) { error.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || uiText("Gagal menyimpan perubahan."); }
  finally { saving.value = false; }
};
</script>
