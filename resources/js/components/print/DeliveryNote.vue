<template>
  <main class="delivery-note">
    <section class="note-page">
    <header class="letterhead"><img :src="'/assets/static/kop/delivery-header.svg'" alt="PT. Moimstone Dasan Indonesia" /></header>
    <h1>{{ t('deliveryNote.title') }}</h1>
    <p class="subtitle">Delivery Note &middot; {{ uiText(note.type) }}</p>
    <table class="details"><tbody><tr>
      <td class="recipient">
        <strong>{{ t('deliveryNote.recipient') }}</strong>
        <p>{{ note.recipient || '—' }}</p><p>{{ note.destination || '—' }}</p>
        <p>{{ t('deliveryNote.phone') }}: {{ note.contact || '—' }}</p>
      </td>
      <td><table class="meta"><tbody>
        <tr><td>{{ t('deliveryNote.number') }}</td><td><strong>{{ note.number }}</strong></td></tr>
        <tr><td>{{ t('sales.date') }}</td><td>{{ displayDate(note.date, { day: '2-digit', month: 'long', year: 'numeric' }) }}</td></tr>
        <!-- <tr><td>{{ t('deliveryNote.reference') }}</td><td>{{ note.reference || '—' }}</td></tr> -->
        <!-- <tr v-if="note.invoice && note.invoice !== note.reference"><td>{{ t('deliveryNote.invoice') }}</td><td>{{ note.invoice }}</td></tr> -->
        <tr v-if="note.po"><td>{{ t('deliveryNote.po') }}</td><td>{{ note.po }}</td></tr>
        <tr><td>{{ t('deliveryNote.courier') }}</td><td>{{ note.courier || '—' }}</td></tr>
        <tr><td>{{ t('deliveryNote.tracking') }}</td><td>{{ note.tracking || '—' }}</td></tr>
        <tr v-if="note.warehouse"><td>{{ t('deliveryNote.warehouse') }}</td><td>{{ note.warehouse }}</td></tr>
        <!-- <tr><td>{{ t('projectInvestment.materials.status') }}</td><td>{{ statusLabel }}</td></tr> -->
      </tbody></table></td>
    </tr></tbody></table>
    <table class="items">
      <colgroup><col style="width:6%" /><col style="width:47%" /><col style="width:40%" /><col style="width:7%" /></colgroup>
      <thead><tr><th>No.</th><th>{{ t('deliveryNote.item') }}</th><th>{{ t('projectInvestment.description') }}</th><th class="quantity">Qty</th></tr></thead>
      <tbody>
        <tr v-for="(item, index) in layout.products" :key="index">
          <td class="quantity">{{ index + 1 }}</td><td><strong>{{ item.product }}</strong><div v-if="item.specification" class="specification">{{ item.specification }}</div></td>
          <td>{{ item.description || '' }}</td><td class="quantity">{{ item.quantity }}</td>
        </tr>
        <tr v-if="!note.items.length"><td colspan="4">{{ t('deliveryNote.empty') }}</td></tr>
      </tbody>
    </table>
    <!-- <div class="total">{{ t('deliveryNote.total') }}: {{ note.totalQuantity }} {{ t('deliveryNote.units') }}</div> -->
    <!-- <p v-if="note.items.some(item => !hasSerial(item))" class="muted">{{ t('deliveryNote.missingSerialHint') }}</p>
    <div class="notes"><strong>{{ t('deliveryNote.notes') }}</strong><br />{{ note.notes || '—' }}</div> -->
    <div v-if="note.damagedSerials?.length || note.damageNotes" class="notes">
      <strong>{{ t('rmaShipping.damagedSerials') }}</strong><br />{{ note.damagedSerials?.join(', ') || '—' }}
      <br /><strong>{{ t('rmaShipping.damageNotes') }}</strong><br />{{ note.damageNotes || '—' }}
    </div>
    <div v-if="serialOverflowsFirstPage" class="document-footer">
    <p class="receipt">{{ t('deliveryNote.receipt') }}</p>
    <table class="signatures"><tbody>
      <tr><td>{{ t('deliveryNote.preparedBy') }}</td><td>{{ t('deliveryNote.sender') }}</td><td>{{ t('deliveryNote.recipient') }}</td></tr>
      <tr><td class="signature-space"></td><td></td><td></td></tr>
      <tr><td><div class="signature-name">{{ t('deliveryNote.signature') }}</div></td><td><div class="signature-name">{{ t('deliveryNote.signature') }}</div></td><td><div class="signature-name">{{ t('deliveryNote.recipientSignature') }}</div></td></tr>
    </tbody></table>
    </div>
    <section v-if="layout.serialBoxes.length" class="serial-appendix" :class="{ 'serial-appendix--next-page': serialOverflowsFirstPage }">
      <h2>{{ t('deliveryNote.serialList') }}</h2>
      <p class="appendix-reference">{{ note.number }}</p>
      <table v-for="(box, index) in layout.serialBoxes" :key="index" class="serial-table">
        <colgroup><col style="width:10%" /><col style="width:45%" /><col style="width:45%" /></colgroup>
        <thead>
          <tr><th colspan="3">{{ box.product }} — {{ t('deliveryNote.box') }} {{ box.number }} ({{ box.units.length }} {{ t('deliveryNote.units') }})</th></tr>
          <tr><th>No.</th><th>S/N</th><th>{{ t('deliveryNote.productNumber') }}</th></tr>
        </thead>
        <tbody><tr v-for="(unit, unitIndex) in box.units" :key="unitIndex">
          <td class="quantity">{{ unitIndex + 1 }}</td><td>{{ unit.serial || t('deliveryNote.missingSerial') }}</td><td>{{ unit.productNumber }}</td>
        </tr></tbody>
      </table>
    </section>
    <div v-if="!serialOverflowsFirstPage" class="document-footer">
    <p class="receipt">{{ t('deliveryNote.receipt') }}</p>
    <table class="signatures"><tbody>
      <tr><td>{{ t('deliveryNote.preparedBy') }}</td><td>{{ t('deliveryNote.sender') }}</td><td>{{ t('deliveryNote.recipient') }}</td></tr>
      <tr><td class="signature-space"></td><td></td><td></td></tr>
      <tr><td><div class="signature-name">{{ t('deliveryNote.signature') }}</div></td><td><div class="signature-name">{{ t('deliveryNote.signature') }}</div></td><td><div class="signature-name">{{ t('deliveryNote.recipientSignature') }}</div></td></tr>
    </tbody></table>
    </div>
    </section>
    <footer class="company-footer"><img :src="'/assets/static/kop/delivery-footer.svg'" alt="Gedung TIFA Lantai 3 suite 301, JL. Kuningan Barat No. 26 Jakarta Selatan 12710. Indonesia. Tel. +6221-293-06714 www.mdi-solutions.com" /></footer>
  </main>
</template>

<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { displayDate, uiText } from '../../utils/uiText';
import { deliveryNoteLayout } from '../../utils/deliveryNoteLayout';

const props = defineProps({ note: { type: Object, required: true } });
const { t } = useI18n();
const layout = computed(() => deliveryNoteLayout(props.note.items));
// Keep a long serial appendix off the signature page. One box of up to 20 rows
// fits the remaining page area in the standard delivery note layout.
const serialOverflowsFirstPage = computed(() => layout.value.serialBoxes.reduce((total, box) => total + box.units.length, 0) > 20);
const hasSerial = item => item.serial !== null && item.serial !== undefined && String(item.serial).trim() !== '';
</script>

<style scoped>
.delivery-note { box-sizing: border-box; width: 182mm; margin: 0; background: white; color: #172033; font: 12px/1.5 Arial, sans-serif; }
.delivery-note * { box-sizing: border-box; }
table { border-spacing: 0; }
.note-page { display: flex; flex-direction: column; min-height: 100vh; }
.letterhead { width: 100%; margin-bottom: 16px; }
.letterhead img, .company-footer img { display: block; width: 100%; height: auto; }
.document-footer { width: 100%; margin-top: auto; break-inside: avoid; page-break-inside: avoid; }
.company-footer { width: 100%; }
h1 { margin: 0; font-size: 22px; font-weight: bold; letter-spacing: 2px; }
.subtitle { color: #64748b; margin: 2px 0 18px; }
.details { width: 100%; margin-bottom: 22px; table-layout: fixed; }
.details td { vertical-align: top; overflow-wrap: anywhere; }
.recipient { padding-right: 28px; width: 66%; }
.recipient p { margin: 3px 0; white-space: pre-line; }
.meta { width: 100%; font-size: 11px; }
.meta td { padding: 2px 0; vertical-align: top; }
.meta td:first-child { color: #64748b; width: 45%; }
.items { width: 100%; border-collapse: collapse; table-layout: fixed; }
.items th { background: #bfbfbf; color: #111; text-align: center; font-size: 14px; }
.items th, .items td { padding: 7px 8px; border: 1px solid #111; vertical-align: middle; overflow-wrap: anywhere; }
.items td { min-height: 55px; }
.items td strong { font-size: 14px; }
.specification { white-space: pre-line; }
.items .quantity { text-align: center; }
.serial-appendix { margin-top: 20px; break-inside: avoid; page-break-inside: avoid; }
.serial-appendix--next-page { break-before: page; page-break-before: always; }
.serial-appendix h2 { margin: 0; font-size: 16px; break-after: avoid; page-break-after: avoid; }
.appendix-reference { margin: 0 0 12px; font-size: 11px; break-after: avoid; page-break-after: avoid; }
.serial-table { width: 112mm; max-width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0 0 24px; color: #111; font: 12px/1.3 Arial, sans-serif; break-inside: avoid; page-break-inside: avoid; }
.serial-table th { background: #aaa; text-align: center; font-weight: bold; }
.serial-table th, .serial-table td { border: 1px solid #111; padding: 2px 6px; height: 20px; overflow-wrap: anywhere; }
.serial-table .quantity { text-align: center; }
.muted { color: #64748b; font-size: 10px; }
.total { text-align: right; margin-top: 8px; font-weight: bold; }
.notes { border: 1px solid #cbd5e1; border-radius: 4px; padding: 10px; margin: 10px 0; width: 100%; white-space: pre-wrap; }
.receipt { margin: 18px 0; font-size: 11px; }
.signatures { width: 100%; text-align: center; table-layout: fixed; margin-top: 24px; }
.signatures td { padding: 0 12px; }
.signature-space { height: 75px; }
.signature-name { border-top: 1px solid #94a3b8; padding-top: 5px; }
.footer { margin-top: 22px; color: #64748b; font-size: 10px; }
thead { display: table-header-group; }
tr, .notes, .receipt, .signatures { break-inside: avoid; page-break-inside: avoid; }
</style>
