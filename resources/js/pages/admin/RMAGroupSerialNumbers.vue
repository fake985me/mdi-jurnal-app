<template>
  <div class="space-y-5">
    <router-link :to="{name: 'Deliveries'}" class="text-indigo-600">{{ $t('ui.kembaliKeDelivery') }}</router-link>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-2xl font-bold">{{ $t('rmaGroup.title') }}</h2>
      <button v-if="group" @click="print" :disabled="printing || saving" class="btn-primary disabled:opacity-50">{{ $t(printing ? 'deliveryNote.loading' : 'deliveryNote.print') }}</button>
    </div>
    <p v-if="loading">{{ $t('common.loading') }}</p>
    <template v-else-if="group">
      <div class="card space-y-2 p-5">
        <p class="font-semibold">{{ group.number }}</p>
        <p>{{ group.recipient_name }} · {{ group.recipient_address }}</p>
        <p class="text-sm text-gray-600">{{ $t('rmaGroup.summary', {count: rows.length, quantity: group.quantity}) }}</p>
        <p class="text-sm text-gray-600">{{ $t('rmaGroup.help') }}</p>
        <div class="flex flex-wrap gap-2 pt-2">
          <button type="button" @click="download" :disabled="saving" class="btn-secondary">{{ $t('ui.downloadTemplate') }}</button>
          <label class="btn-primary cursor-pointer">{{ $t('ui.importExcel') }}<input type="file" class="hidden" accept=".xlsx,.xls,.csv" :disabled="saving || !editable" @change="upload" /></label>
        </div>
      </div>
      <form @submit.prevent="save" class="space-y-4">
        <fieldset :disabled="saving || !editable" class="card grid gap-4 p-5 md:grid-cols-2">
          <div><label for="group-courier" class="mb-1 block text-sm">{{ $t('deliveryNote.courier') }}</label><input id="group-courier" v-model="details.courier" maxlength="100" class="input" /></div>
          <div><label for="group-tracking" class="mb-1 block text-sm">{{ $t('deliveries.trackingNumber') }}</label><input id="group-tracking" v-model="details.tracking_number" maxlength="100" class="input" /></div>
          <div class="md:col-span-2"><label for="group-notes" class="mb-1 block text-sm">{{ $t('deliveryNote.notes') }}</label><textarea id="group-notes" v-model="details.notes" maxlength="2000" rows="2" class="input"></textarea></div>
        </fieldset>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
          <table class="w-full min-w-[1160px] text-left text-sm">
            <thead class="bg-gray-50"><tr><th class="p-4">{{ $t('ui.rmaCode') }} / {{ $t('sales.product') }}</th><th class="p-4">{{ $t('rmaShipping.damagedSerials') }} *</th><th class="p-4">{{ $t('rmaShipping.damageNotes') }} *</th><th class="p-4">{{ $t('rmaShipping.replacementSerials') }}</th><th class="p-4">{{ $t('deliveryNote.productNumber') }} ({{ $t('ui.optional') }})</th></tr></thead>
            <tbody v-for="(row, index) in rows" :key="row.shipment.id" :data-shipment-id="row.shipment.id" class="border-t border-gray-200">
              <tr>
                <td class="p-4 align-top"><p class="font-semibold">{{ row.shipment.rma?.rma_code }}</p><p>{{ row.shipment.product?.title }}</p><p class="mt-1">{{ $t('sales.quantity') }}: {{ row.shipment.quantity }}</p><p class="mt-1 text-xs text-gray-500">{{ $t(isReplacement(row) ? 'rmaShipping.replacement' : 'rmaShipping.repair') }}</p></td>
                <td class="min-w-56 p-4 align-top"><label class="sr-only" :for="`original-${row.shipment.id}`">{{ $t('rmaShipping.damagedSerials') }}</label><textarea :id="`original-${row.shipment.id}`" v-model="row.originals" required :disabled="saving || !editable" rows="3" class="input font-mono"></textarea></td>
                <td class="min-w-64 p-4 align-top"><label class="sr-only" :for="`damage-${row.shipment.id}`">{{ $t('rmaShipping.damageNotes') }}</label><textarea :id="`damage-${row.shipment.id}`" v-model="row.damage" required maxlength="5000" :disabled="saving || !editable" rows="3" class="input"></textarea></td>
                <td class="min-w-56 p-4 align-top"><template v-if="isReplacement(row)"><label class="sr-only" :for="`replacement-${row.shipment.id}`">{{ $t('rmaShipping.replacementSerials') }}</label><textarea :id="`replacement-${row.shipment.id}`" v-model="row.serials" required :disabled="saving || !editable" rows="3" class="input font-mono"></textarea><p class="mt-1 text-xs text-gray-500">{{ $t('bulkInspection.serialCount', {count: split(row.serials).length, quantity: row.shipment.quantity}) }}</p></template><p v-else class="text-xs text-gray-500">{{ $t('rmaShipping.repairHelp') }}</p></td>
                <td class="min-w-48 p-4 align-top"><label class="sr-only" :for="`product-number-${row.shipment.id}`">{{ $t('deliveryNote.productNumber') }}</label><textarea :id="`product-number-${row.shipment.id}`" v-model="row.numbers" :disabled="saving || !editable" rows="3" class="input font-mono"></textarea><p class="mt-1 text-xs text-gray-500">{{ $t('rmaShipping.productNumberHelp') }}</p></td>
              </tr>
              <tr v-if="rowErrors(index).length"><td colspan="5" class="px-4 pb-4 text-red-700" role="alert"><p v-for="message in rowErrors(index)" :key="message">{{ message }}</p></td></tr>
            </tbody>
          </table>
        </div>
        <p v-if="message" class="text-sm text-green-700" role="status">{{ message }}</p>
        <p v-if="error" class="text-sm text-red-700" role="alert">{{ error }}</p>
        <p v-if="!editable" class="text-sm text-amber-700">{{ $t('rmaShipping.locked') }}</p>
        <button v-if="editable" type="submit" :disabled="saving" class="btn-primary disabled:opacity-50">{{ $t(saving ? 'sales.saving' : 'rmaGroup.save') }}</button>
      </form>
    </template>
    <p v-else-if="error" role="alert" class="text-red-700">{{ error }}</p>
  </div>
</template>

<script setup>
import {ref, computed, onMounted} from 'vue';
import {useRoute} from 'vue-router';
import {useI18n} from 'vue-i18n';
import {useAuthStore} from '../../stores/auth';
import api from '../../services/api';
import {printDeliveryNote} from '../../utils/printDeliveryNote';

const route = useRoute(), auth = useAuthStore(), {t} = useI18n();
const group = ref(null), rows = ref([]), loading = ref(true), saving = ref(false), printing = ref(false);
const details = ref({courier: '', tracking_number: '', notes: ''});
const error = ref(''), message = ref(''), errors = ref({});
const endpoint = `/rma-shipment-groups/${route.params.id}`;
const split = value => value.split(/[,\n]+/).map(serial => serial.trim()).filter(Boolean);
const numberLines = (value, quantity) => {
  const values = value.split(/\r?\n/).map(number => number.trim() === '' ? null : number.trim());
  while (values.length > quantity && values.at(-1) === null) values.pop();
  while (values.length < quantity) values.push(null);
  return values;
};
const isReplacement = row => row.shipment.rma?.resolution === 'replace';
const editable = computed(() => group.value?.status === 'pending' && ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const rowErrors = index => Object.entries(errors.value).filter(([key]) => key === `items.${index}` || key.startsWith(`items.${index}.`)).flatMap(([, values]) => values);
const setGroup = data => {
  group.value = data;
  details.value = {courier: data.courier || '', tracking_number: data.tracking_number || '', notes: data.notes || ''};
  rows.value = data.shipments.map(shipment => ({shipment,
    originals: (shipment.damaged_serial_numbers?.length ? shipment.damaged_serial_numbers : split(shipment.rma?.returned_serial_number || shipment.rma?.serial_number || '')).join('\n'),
    damage: shipment.damage_notes || shipment.rma?.condition || '', serials: (shipment.serial_numbers || []).join('\n'),
    numbers: (shipment.product_numbers || []).map(number => number ?? '').join('\n'),
    initialNumbers: (shipment.product_numbers || []).map(number => number ?? '').join('\n')}));
};
const report = err => {errors.value = err.response?.data?.errors || {}; error.value = Object.values(errors.value).flat()[0] || err.response?.data?.message || t('rmaGroup.failed');};
onMounted(async () => {try {setGroup((await api.get(endpoint)).data);} catch (err) {report(err);} finally {loading.value = false;}});
const save = async () => {
  if (saving.value || !editable.value) return;
  saving.value = true; error.value = ''; message.value = ''; errors.value = {};
  try {
    const items = rows.value.map(row => ({id: row.shipment.id, damaged_serial_numbers: split(row.originals), damage_notes: row.damage.trim(),
      ...(isReplacement(row) ? {serial_numbers: split(row.serials)} : {}),
      ...(row.numbers.trim() !== '' || row.numbers !== row.initialNumbers ? {product_numbers: numberLines(row.numbers, row.shipment.quantity)} : {})}));
    setGroup((await api.post(`${endpoint}/serials`, {items, ...details.value})).data);
    message.value = t('rmaShipping.saved');
  } catch (err) {report(err);} finally {saving.value = false;}
};
const download = async () => {
  try {
    const response = await api.get(`${endpoint}/serial-template`, {responseType: 'blob'});
    const url = URL.createObjectURL(response.data); const link = document.createElement('a');
    link.href = url; link.download = `serial_template_${group.value.number}.xlsx`; link.click(); URL.revokeObjectURL(url);
  } catch (err) {report(err);}
};
const upload = async event => {
  const file = event.target.files[0]; if (!file || !editable.value || saving.value) return;
  saving.value = true; error.value = ''; errors.value = {}; message.value = '';
  try {const data = new FormData(); data.append('file', file);
    setGroup((await api.post(`${endpoint}/import-serials`, data, {headers: {'Content-Type': 'multipart/form-data'}})).data);
    message.value = t('rmaShipping.saved');
  } catch (err) {report(err);} finally {saving.value = false; event.target.value = '';}
};
const print = async () => {printing.value = true; try {await printDeliveryNote(`rmagroup-${group.value.id}`);} catch (err) {error.value = err.message;} finally {printing.value = false;}};
</script>
