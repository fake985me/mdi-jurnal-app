<template>
  <section class="space-y-5">
    <p class="rounded-lg bg-blue-50 p-4 text-sm text-blue-900">{{ t('installation.adjustmentHelp') }}</p>
    <form v-if="canWrite && ['approved', 'active'].includes(report.project.status)" @submit.prevent="save" class="card p-5 space-y-4" data-testid="installation-adjustments">
      <h3 class="font-semibold">{{ t('installation.adjustmentTitle') }}</h3>
      <div class="grid gap-4 sm:grid-cols-2">
        <label>{{ t('installation.item') }}<select v-model="form.installation_budget_line_id" required class="input"><option value="" disabled>—</option><option v-for="line in report.lines" :key="line.id" :value="line.id">{{ line.name }} ({{ line.quantity }} {{ line.unit }})</option></select></label>
        <label>{{ t('installation.adjustmentCause') }}<select v-model="form.cause" class="input"><option v-for="cause in causes" :key="cause" :value="cause">{{ t(`installation.adjustmentCauses.${cause}`) }}</option></select></label>
        <label v-if="form.cause !== 'scope_reduction'">{{ t('installation.adjustmentSource') }}<select v-model="form.source_entry_id" required class="input"><option value="" disabled>—</option><option v-for="entry in sources" :key="entry.id" :value="entry.id">#{{ entry.id }} · {{ t(`installation.kinds.${entry.kind}`) }} · {{ remaining(entry) }} · {{ entry.reference }}</option></select></label>
        <label>{{ t('installation.reductionQuantity') }}<input v-model.number="form.quantity" type="number" min="0.001" step="0.001" :max="maximum" required class="input" /></label>
        <label>{{ t('sales.date') }}<input v-model="form.adjustment_date" type="date" required class="input" /></label>
      </div>
      <p v-if="form.cause === 'scope_reduction' && selectedLine" class="text-sm text-indigo-700">{{ t('installation.revisedQuantity') }}: {{ Number(selectedLine.quantity) - Number(form.quantity || 0) }} {{ selectedLine.unit }}</p>
      <div v-if="form.cause === 'material_return'" class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
        <label>{{ t('installation.returnDestination') }}<select v-model="form.return_destination" class="input"><option value="office">{{ t('installation.returnOffice') }}</option><option value="supplier">{{ t('installation.returnSupplier') }}</option></select></label>
        <label>{{ t('installation.returnSupply') }}<select v-model="form.supply_entry_id" required class="input"><option value="" disabled>—</option><option v-for="entry in supplies" :key="entry.id" :value="entry.id">#{{ entry.id }} · {{ t(`installation.kinds.${entry.kind}`) }} · {{ remaining(entry) }} · {{ entry.reference }}</option></select></label>
        <label v-if="form.return_destination === 'office'">{{ t('sales.product') }}<select v-model="form.product_id" :disabled="!!supplyProduct" class="input"><option value="">{{ supplyProduct?.title || t('installation.unregisteredProjectMaterial') }}</option><option v-for="product in products" :key="product.id" :value="product.id">{{ product.title }}</option></select></label>
        <label v-if="form.return_destination === 'office' && (supplyProduct || form.product_id) && !supply?.returned_item_id">{{ t('installation.returnWarehouse') }}<select v-model="form.warehouse_id" class="input"><option value="">{{ supply?.current_stock?.warehouse?.name || t('ui.default') }}</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="warehouse.id">{{ warehouse.name }}</option></select></label>
        <p v-if="form.return_destination === 'office' && !supplyProduct && !form.product_id" class="text-sm text-indigo-700 sm:col-span-2">{{ t('installation.returnProjectMaterialHelp') }}</p>
        <label v-if="supplySerials.length" class="sm:col-span-2">{{ t('installation.returnSerials') }}<textarea v-model="serialText" rows="3" required class="input" /><p class="break-words text-xs text-gray-500">{{ supplySerials.join(', ') }}</p></label>
        <p class="text-xs text-gray-500 sm:col-span-2">{{ t('installation.returnStockHelp') }}</p>
      </div>
      <label class="block">{{ t('installation.adjustmentReason') }}<textarea v-model="form.reason" required maxlength="5000" rows="3" class="input" /></label>
      <p v-if="form.cause === 'input_correction'" class="text-xs text-gray-500">{{ t('installation.inputCorrectionHelp') }}</p>
      <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
      <p v-if="success" role="status" class="text-sm text-green-700">{{ success }}</p>
      <button :disabled="saving || !selectedLine || (form.cause !== 'scope_reduction' && !sources.length)" class="btn-primary disabled:opacity-40">{{ saving ? t('sales.saving') : t('common.save') }}</button>
    </form>
    <ProjectMaterialStocks :stocks="report.project_material_stocks || []" />
    <div class="table-wrapper"><div class="card-header font-semibold">{{ t('installation.adjustmentHistory') }}</div><div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-3">{{ t('sales.date') }}</th><th class="p-3">{{ t('installation.item') }}</th><th class="p-3">{{ t('installation.adjustmentCause') }}</th><th class="p-3">{{ t('installation.reductionQuantity') }}</th><th class="p-3">{{ t('installation.adjustmentReason') }}</th><th class="p-3">{{ t('ui.recordedBy') }}</th></tr></thead><tbody><tr v-for="row in report.adjustments || []" :key="row.id" class="border-t"><td class="p-3 whitespace-nowrap">{{ row.adjustment_date?.slice(0, 10) }}<p class="text-xs">ADJ-{{ row.id }}</p></td><td class="p-3">{{ row.line?.name }}</td><td class="p-3">{{ t(`installation.adjustmentCauses.${row.cause}`) }}<p v-if="row.source_entry_id" class="text-xs">#{{ row.source_entry_id }}</p></td><td class="p-3">{{ row.quantity }} {{ row.line?.unit }}</td><td class="p-3 whitespace-pre-wrap">{{ row.reason }}<p v-if="row.cause === 'scope_reduction'" class="text-xs">{{ row.details.budget_quantity_before }} → {{ row.details.budget_quantity_after }}</p><p v-if="row.details.serial_numbers?.length" class="text-xs">{{ row.details.serial_numbers.join(', ') }}</p></td><td class="p-3">{{ row.user?.name }}</td></tr><tr v-if="!report.adjustments?.length"><td colspan="6" class="p-6 text-center text-gray-500">{{ t('installation.noEntries') }}</td></tr></tbody></table></div></div>
  </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../services/api';
import ProjectMaterialStocks from './ProjectMaterialStocks.vue';
const props = defineProps({ report: { type: Object, required: true }, baseUrl: { type: String, required: true }, canWrite: Boolean });
const emit = defineEmits(['saved']);
const { t } = useI18n();
const causes = ['input_correction', 'material_return', 'scope_reduction', 'progress_correction'];
const form = ref({ request_key: crypto.randomUUID(), return_destination: 'office', installation_budget_line_id: '', cause: 'input_correction', source_entry_id: '', supply_entry_id: '', quantity: 1,
  adjustment_date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()), reason: '', product_id: '', warehouse_id: '' });
const saving = ref(false), error = ref(''), success = ref(''), products = ref([]), warehouses = ref([]), serialText = ref('');
const selectedLine = computed(() => props.report.lines.find(line => line.id === Number(form.value.installation_budget_line_id)));
const remaining = entry => Math.round(((Number(entry.quantity) || 0) + props.report.entries.filter(row => !row.voided_at && Number(row.adjustment_source_id) === entry.id).reduce((sum, row) => sum + Number(row.quantity), 0)) * 1000) / 1000;
const originals = computed(() => props.report.entries.filter(entry => !entry.voided_at && !entry.adjustment_id && entry.installation_budget_line_id === Number(form.value.installation_budget_line_id) && remaining(entry) > 0));
const sources = computed(() => originals.value.filter(entry => (form.value.cause === 'material_return' ? ['delivery'] : form.value.cause === 'progress_correction' ? ['installation', 'testing'] : ['delivery', 'installation', 'testing']).includes(entry.kind)));
const source = computed(() => sources.value.find(entry => entry.id === Number(form.value.source_entry_id)));
const supplies = computed(() => originals.value.filter(entry => ['purchase', 'stock'].includes(entry.kind)));
const supply = computed(() => supplies.value.find(entry => entry.id === Number(form.value.supply_entry_id)));
const supplyProduct = computed(() => supply.value?.current_stock?.product || supply.value?.returned_item?.product || supply.value?.serial_product);
const supplySerials = computed(() => supply.value?.serial_numbers || (supply.value?.returned_item?.serial_number ? [supply.value.returned_item.serial_number] : []));
const maximum = computed(() => form.value.cause === 'scope_reduction' ? Number(selectedLine.value?.quantity || 0) : source.value ? remaining(source.value) : 1000000);
watch(() => [form.value.installation_budget_line_id, form.value.cause], () => { form.value.source_entry_id = ''; form.value.supply_entry_id = ''; error.value = ''; success.value = ''; });
watch(source, entry => { const match = entry?.reference?.match(/^DN-INSTALLATION-(\d+)$/); form.value.supply_entry_id = match ? Number(match[1]) : ''; });
watch(supply, () => { form.value.product_id = ''; form.value.warehouse_id = ''; serialText.value = ''; });
watch(() => form.value.cause, async cause => {
  if (cause !== 'material_return') return;
  try {
    const [p, w] = await Promise.all([api.get('/products', { params: { per_page: 100 } }), api.get('/warehouses')]);
    products.value = (p.data.data || p.data).filter(product => !product.is_asset);
    warehouses.value = w.data.data || w.data;
  } catch { error.value = t('installation.loadError'); }
});
const save = async () => {
  if (saving.value) return;
  saving.value = true; error.value = ''; success.value = '';
  try {
    await api.post(`${props.baseUrl}/adjustments`, { ...form.value, source_entry_id: form.value.source_entry_id || null,
      supply_entry_id: form.value.supply_entry_id || null, product_id: form.value.product_id || supplyProduct.value?.id || null,
      warehouse_id: form.value.warehouse_id || null, serial_numbers: serialText.value.split(/[,\n]+/).map(value => value.trim()).filter(Boolean) });
    success.value = t('installation.saved'); form.value.reason = ''; form.value.request_key = crypto.randomUUID(); serialText.value = ''; emit('saved');
  } catch (err) { error.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || t('installation.saveError'); }
  finally { saving.value = false; }
};
</script>
