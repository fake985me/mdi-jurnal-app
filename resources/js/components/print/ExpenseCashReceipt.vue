<template>
  <article class="cash-receipt">
    <div class="letterhead">
      <img :src="'/assets/static/kop/delivery-header.svg'" alt="PT. Moimstone Dasan Indonesia" />
      <p>Gedung TIFA Lantai 3 suite 301, Jl. Kuningan Barat No. 26, Jakarta Selatan 12710, Indonesia.</p>
      <p>Tel. +6221-293-06714 · www.mdi-solutions.com</p>
    </div>
    <header><h1>{{ labels.cashTitle }}</h1><p>{{ labels.number }}: <strong>{{ expense.expense_number }}</strong></p></header>
    <dl><div><dt>{{ labels.paidTo }}</dt><dd>{{ expense.vendor_name || '____________________________' }}</dd></div><div><dt>{{ labels.paymentDate }}</dt><dd>{{ date(expense.payment?.payment_date) }}</dd></div></dl>
    <table><thead><tr><th>{{ labels.description }}</th><th class="number">{{ labels.amount }}</th></tr></thead><tbody><tr v-for="(item, index) in expense.items" :key="item.id || index"><td>{{ item.description || item.category?.name || '—' }}</td><td class="number">{{ money(item.amount) }}</td></tr></tbody></table>
    <section class="totals"><p>{{ labels.subtotal }}<span>{{ money(expense.subtotal) }}</span></p><p>{{ labels.tax }}<span>{{ money(expense.tax_amount) }}</span></p><p class="grand-total">{{ labels.total }}<strong>{{ money(expense.total_amount) }}</strong></p></section>
    <section v-if="expense.notes" class="notes"><strong>{{ labels.notes }}</strong><p>{{ expense.notes }}</p></section>
    <footer><section><p>{{ labels.preparedBy }}</p><div class="signature"></div><p>{{ expense.user?.name || '____________________' }}</p></section><section><p>{{ labels.receivedBy }}</p><div class="signature"></div><p>{{ expense.vendor_name || '____________________' }}</p></section></footer>
    <p class="hint">{{ labels.signatureHint }}</p>
  </article>
</template>

<script setup>
const props = defineProps({ expense: { type: Object, required: true }, labels: { type: Object, required: true }, locale: { type: String, default: 'id-ID' } });
const money = value => new Intl.NumberFormat(props.locale, { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value || 0));
const date = value => value ? new Date(String(value).slice(0,10) + 'T12:00:00').toLocaleDateString(props.locale) : '—';
</script>

<style scoped>
.cash-receipt { font: 12px/1.4 Arial, sans-serif; color: #111827; background: white; width: 100%; box-sizing: border-box; padding: 0; }
.letterhead { border-bottom: 2px solid #111827; padding-bottom: 4px; margin-bottom: 6px; text-align: center; }
.letterhead img { display: block; width: 100%; height: 48px; object-fit: contain; }
.letterhead p { margin: 1px 0; font-size: 10px; line-height: 1.3; }
header { border-bottom: 1px solid #cbd5e1; padding-bottom: 6px; margin-bottom: 8px; }
h1 { font-size: 18px; margin: 0 0 6px; text-align: center; }
p { margin: 2px 0; }
dl { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 8px; }
dt { color: #475569; } dd { margin: 4px 0 0; font-weight: 600; overflow-wrap: anywhere; }
table { width: 100%; border-collapse: collapse; } th, td { padding: 6px 8px; border-bottom: 1px solid #cbd5e1; text-align: left; overflow-wrap: anywhere; } th { background: #f1f5f9; }
.number { text-align: right; white-space: nowrap; }
.totals { margin: 6px 0 6px auto; width: 55%; } .totals p { display: flex; justify-content: space-between; gap: 12px; } .grand-total { border-top: 1px solid #111827; padding-top: 6px; font-size: 14px; }
.notes { white-space: pre-wrap; overflow-wrap: anywhere; }
footer { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; text-align: center; margin-top: 6px; break-inside: avoid; } .signature { height: 32px; border-bottom: 1px solid #64748b; }
.hint { margin-top: 4px; font-size: 11px; color: #475569; }
</style>
