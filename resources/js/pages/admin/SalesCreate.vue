<template><div>
  <section v-if="!isEditing && !isViewing && invoice.canCreate" class="card p-5 mb-6">
    <h1 class="text-lg font-semibold text-gray-900">{{ $t('salesEntry.title') }}</h1>
    <p class="text-sm text-gray-500 mt-1">{{ $t('salesEntry.subtitle') }}</p>
    <div class="flex flex-wrap gap-3 mt-4">
      <button type="button" @click="setTransactionKind('goods')" :aria-pressed="!invoiceMode" :disabled="saving || invoice.saving" :class="!invoiceMode ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border border-gray-200'" class="rounded-xl px-5 py-3 text-sm font-semibold disabled:opacity-50">{{ $t('salesEntry.goods') }}</button>
      <button type="button" @click="setTransactionKind('invoice')" :aria-pressed="invoiceMode" :disabled="saving || invoice.saving" :class="invoiceMode ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border border-gray-200'" class="rounded-xl px-5 py-3 text-sm font-semibold disabled:opacity-50">{{ $t('salesEntry.invoice') }}</button>
    </div>
  </section>
  <p v-if="!isEditing && !isViewing && !invoice.canCreate" role="alert" class="card p-6 text-red-700">{{ $t('projectCreate.readOnly') }}</p>
  <template v-else-if="invoiceMode">
  <div class="max-w-5xl mx-auto space-y-6">
    <router-link :to="{ name: 'Sales' }" class="text-indigo-600 hover:underline">{{ invoice.t('salesBilling.back') }}</router-link>
    <div><h1 class="text-2xl font-bold text-gray-900">{{ invoice.t('salesBilling.createInvoice') }}</h1><p class="mt-1 text-sm text-gray-500">{{ invoice.t('salesBilling.subtitle') }}</p></div>
    <p v-if="!invoice.canCreate" role="alert" class="card p-6 text-red-700">{{ invoice.t('projectCreate.readOnly') }}</p>
    <p v-else-if="invoice.loading" class="card p-8">{{ invoice.t('common.loading') }}</p>
    <div v-else-if="invoice.loadError" role="alert" class="card p-6 text-red-700"><p>{{ invoice.loadError }}</p><button @click="invoice.loadOptions" class="btn-secondary mt-3">{{ invoice.t('projectsPage.retry') }}</button></div>
    <form v-else @submit.prevent="invoice.submit" class="space-y-6">
      <fieldset :disabled="invoice.saving" class="space-y-6 min-w-0">
        <section class="card p-6 space-y-4">
          <h2 class="text-lg font-semibold">{{ invoice.t('salesBilling.recipient') }}</h2>
          <div class="flex flex-wrap gap-4 text-sm">
            <label><input v-model="invoice.recipientMode" type="radio" name="recipient-mode" value="existing" /> {{ invoice.t('projectCreate.existingCustomer') }}</label>
            <label><input v-model="invoice.recipientMode" type="radio" name="recipient-mode" value="manual" /> {{ invoice.t('salesBilling.otherRecipient') }}</label>
          </div>
          <label v-if="invoice.recipientMode === 'existing'" class="block text-sm">{{ invoice.t('projectCreate.selectCustomer') }}
            <select v-model="invoice.form.customer_id" required @change="invoice.fillCustomer" name="customer_id" class="input mt-1"><option value="">{{ invoice.t('projectCreate.selectCustomer') }}</option><option v-for="customer in invoice.customers" :key="customer.id" :value="customer.id">{{ customer.name }}{{ customer.company ? ` — ${customer.company}` : '' }}</option></select>
          </label>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block text-sm">{{ invoice.t('projectCreate.customerName') }}<input v-model="invoice.form.customer_name" name="customer_name" required :readonly="invoice.recipientMode === 'existing'" class="input mt-1 read-only:bg-gray-50" maxlength="255" /></label>
            <label class="block text-sm">{{ invoice.t('projectCreate.phone') }}<input v-model="invoice.form.customer_phone" name="customer_phone" :readonly="invoice.recipientMode === 'existing'" class="input mt-1 read-only:bg-gray-50" maxlength="50" /></label>
            <label class="block text-sm">{{ invoice.t('projectCreate.email') }}<input v-model="invoice.form.customer_email" name="customer_email" type="email" :readonly="invoice.recipientMode === 'existing'" class="input mt-1 read-only:bg-gray-50" maxlength="255" /></label>
            <label class="block text-sm">{{ invoice.t('projectCreate.customerAddress') }}<textarea v-model="invoice.form.customer_address" name="customer_address" :readonly="invoice.recipientMode === 'existing'" class="input mt-1 read-only:bg-gray-50" rows="2" maxlength="1000"></textarea></label>
          </div>
        </section>
        <section class="card p-6 space-y-4">
          <h2 class="text-lg font-semibold">{{ invoice.t('salesBilling.invoiceInformation') }}</h2>
          <div class="grid sm:grid-cols-3 gap-4">
            <label class="block text-sm">{{ invoice.t('salesBilling.invoiceDate') }}<input v-model="invoice.form.invoice_date" name="invoice_date" type="date" required class="input mt-1" /></label>
            <label class="block text-sm">{{ invoice.t('salesBilling.dueDate') }}<input v-model="invoice.form.due_date" name="due_date" type="date" :min="invoice.form.invoice_date" required class="input mt-1" /></label>
            <label class="block text-sm">{{ invoice.t('salesBilling.salesPerson') }}<select v-model="invoice.form.sales_person_id" name="sales_person_id" required class="input mt-1"><option value="">{{ invoice.t('projectCreate.selectSales') }}</option><option v-for="person in invoice.salesPeople" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
          </div>
          <p v-if="!invoice.salesPeople.length" class="text-sm text-amber-800">{{ invoice.t('projectCreate.noSales') }} <router-link to="/dashboard/sales-people" target="_blank" rel="noopener" class="underline">{{ invoice.t('projectCreate.manageSales') }}</router-link> <button type="button" @click="invoice.loadOptions" class="underline ml-2">{{ invoice.t('projectCreate.refreshOptions') }}</button></p>
        </section>
        <section class="card p-6 space-y-4">
          <div class="flex flex-wrap justify-between items-center gap-3"><h2 class="text-lg font-semibold">{{ invoice.t('salesBilling.charges') }}</h2><button type="button" @click="invoice.addCharge" class="btn-secondary">{{ invoice.t('salesBilling.addCharge') }}</button></div>
          <div v-for="(item, index) in invoice.form.items" :key="item.key" class="grid sm:grid-cols-[1fr_220px_auto] items-end gap-3 border-b pb-4">
            <label class="block text-sm">{{ invoice.t('salesBilling.description') }} {{ index + 1 }}<input v-model="item.description" :name="`description-${index}`" required class="input mt-1" maxlength="500" /></label>
            <label class="block text-sm">{{ invoice.t('salesBilling.amount') }}<input v-model.number="item.amount" :name="`amount-${index}`" type="number" min="0.01" max="9999999999.99" step="0.01" required class="input mt-1" /></label>
            <button type="button" @click="invoice.form.items.splice(index, 1)" :disabled="invoice.form.items.length === 1" class="btn-secondary text-red-600 disabled:opacity-40">{{ invoice.t('projectCreate.remove') }}</button>
          </div>
          <p class="text-right font-semibold">{{ invoice.t('sales.total') }}: {{ invoice.currency(invoice.total) }}</p>
          <label class="block text-sm">{{ invoice.t('projectCreate.notes') }}<textarea v-model="invoice.form.notes" name="notes" class="input mt-1" rows="3" maxlength="5000"></textarea></label>
          <p class="rounded-lg bg-indigo-50 p-3 text-sm text-indigo-900">{{ invoice.t('salesBilling.noStockHint') }}</p>
        </section>
        <div v-if="invoice.error" role="alert" class="rounded-xl bg-red-50 p-4 text-red-700"><p>{{ invoice.error }}</p><ul class="mt-2 list-disc pl-5 text-sm"><li v-for="message in invoice.fieldErrors" :key="message">{{ message }}</li></ul></div>
        <div class="flex flex-wrap justify-end gap-3"><router-link :to="{ name: 'Sales' }" class="btn-secondary">{{ invoice.t('common.cancel') }}</router-link><button type="submit" :disabled="invoice.saving" class="btn-primary">{{ invoice.t(invoice.saving ? 'salesBilling.saving' : 'salesBilling.save') }}</button></div>
      </fieldset>
    </form>
  </div>
</template>
  <template v-else>
  <div class="space-y-6 animate-fade-in">
    <!-- Breadcrumb & Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <button @click="$router.push({ name: 'Sales' })" class="p-2 hover:bg-gray-100 rounded-lg transition-colors shrink-0">
          <span class="text-xl">←</span>
        </button>
        <div class="min-w-0">
          <p class="text-xs text-indigo-600 font-medium cursor-pointer hover:underline" @click="$router.push({ name: 'Sales' })">
            {{ $t('labels.sale') }}
          </p>
          <h2 class="text-lg sm:text-2xl font-bold text-gray-900 truncate">
            {{ isViewing ? $t('ui.viewSalesOrder') : isEditing ? $t('ui.editSalesOrder') : $t('ui.createSalesOrder') }}
          </h2>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2 sm:gap-3">
        <select v-if="!isViewing" v-model="form.status" class="input w-40 text-sm">
          <option value="pending">{{ $t('sales.salesOrders') }}</option>
          <option value="completed">{{ $t('labels.completed') }}</option>
        </select>
        <!-- Export & Delivery buttons shown only when editing -->
        <template v-if="isEditing && viewingSale">
          <button v-if="viewingSale.delivery" type="button" @click="printShippingNote" :disabled="printingNote" class="px-4 py-2 border border-blue-600 text-blue-600 rounded-lg text-sm font-medium disabled:opacity-50">{{ $t(printingNote ? 'deliveryNote.loading' : 'deliveryNote.print') }}</button>
          <button type="button" @click="exportExcel(viewingSale.id, viewingSale.invoice_number,)" class="px-4 py-2 border border-green-600 text-green-600 rounded-lg hover:bg-green-50 text-sm font-medium transition-colors">{{ $t('sales.excel') }}
          </button>
          <button type="button" @click="downloadPdf(viewingSale.id, viewingSale.invoice_number,)" class="px-4 py-2 bg-linear-to-r from-red-500 to-red-600 text-white rounded-lg hover:from-red-600 hover:to-red-700 text-sm font-medium shadow-sm transition-all">{{ $t('sales.pdf') }}
          </button>
          <button type="button" @click=" printPdf(viewingSale.id, viewingSale.invoice_number)" :disabled="printing"
            class="px-4 py-2 bg-linear-to-r from-indigo-500 to-indigo-600 text-white rounded-lg hover:from-indigo-600 hover:to-indigo-700 text-sm font-medium disabled:opacity-50">
            {{ printing ? $t('ui.loadingPdf') : $t('ui.printPdf') }}
          </button>
          <button v-if=" !isViewing && !viewingSale.delivery && ['pending', 'completed'].includes( viewingSale.status, )" type="button" @click="openDeliveryModal"
            class="px-4 py-2 bg-linear-to-r from-teal-500 to-teal-600 text-white rounded-lg hover:from-teal-600 hover:to-teal-700 text-sm font-medium shadow-sm transition-all">{{ $t('sales.delivery') }}
          </button>
        </template>
        <p class="text-2xl font-bold text-red-600">
          Total Rp{{ formatPrice(calculateGrandTotal()) }}
        </p>
      </div>
    </div>

    <!-- Wrapper container to center it on screens, but remove styling when printing -->
    <div v-if="viewingSale && (isViewing || printing)" :style="isViewing ? undefined : { position: 'fixed', left: '-10000px', top: 0 }" class="bg-gray-100 py-4 sm:py-8 overflow-x-auto rounded-xl print:bg-white print:py-0 print:overflow-visible">
      <!-- The Letter Page -->
      <div ref="invoicePreview" class="mx-auto bg-white shadow-lg w-204 min-h-264 p-24 print:w-204 print:min-h-264 print:p-24 print:shadow-none print:mx-0">
        <!-- Page Content Goes Here -->
        <!-- Invoice Header -->
        <div class="flex items-center justify-between border-b border-blue-900 p-0" style="margin-bottom: 20px; padding-bottom: -12%; margin-top: -12%;">
          <div>
            <!-- Your Company Logo (Optional) -->
            <img src="/public/assets/static/kop/header mdi kiri.png" :alt="$t('ui.companyLogo')" class="flex items-start justify-between relative w-28 top-6" style="margin-left: 0px; margin-right: 12%" />
            <img src="/public/assets/static/kop/header mdi kanan.png" :alt="$t('ui.companyLogo')" class="flex items-end justify-between relative w-72" style="margin-left: 340px; margin-right: 0px; top: -24px;"/>
          </div>
        </div>

        <p v-if="isViewing && error" class="rounded-lg bg-red-50 p-1 text-sm text-red-700">
          {{ $ui(error) }}
        </p>
        <!-- Invoice Detail Preview -->
        <div v-if="viewingSale">
          <!-- Customer & Sale Info -->
          <div style="display: grid; grid-template-columns: 2fr 2fr; gap: 185px; margin-bottom: 24px;">
            <div>
              <p style="font-weight: bold; font-size: 16px">{{ $t('ui.to2') }}</p>
              <p v-if="viewingSale.customer_name" style="font-size: 14px; margin-left: 40px; text-decoration-line: underline; font-style: italic;">{{ viewingSale.customer_name }}</p>
              <p v-if="viewingSale.customer_address" style="font-size: 12px; color: #666; margin-left: 40px; margin-top: 2px;">{{ viewingSale.customer_address }}</p>
              <p v-if="viewingSale.customer_phone" style="font-size: 12px; color: #666; margin-left: 40px; margin-top: 2px;">{{ viewingSale.customer_phone }}</p>
              <p v-if="viewingSale.customer_email" style="font-size: 12px; color: #666; margin-left: 40px; margin-top: 2px;">{{ viewingSale.customer_email }}</p>
            </div>
            <div>
              <div class="space-y-1 text-[12px] p-3.5" style="background-color: #f3f4f6; padding-top: 12px;">
                <div class="flex justify-between">
                  <span class="text-gray-500">{{ $t('ui.invoiceNo') }}
                    {{ viewingSale.invoice_number }}
                  </span>
                </div>
                <div class="flex justify-between">
                  <span class="text-gray-500">{{ $t('ui.date') }}
                    {{formatDateLong(viewingSale.sale_date,)}}
                  </span>
                </div>
                <div class="flex justify-between">
                  <span class="text-gray-500">{{ $t('ui.referencePo2') }}
                    {{ viewingSale.po_number || "-" }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Items Table -->
          <div class="border border-gray-200 rounded-lg overflow-hidden mb-6">
            <table class="min-w-full">
              <thead>
                <tr class="bg-blue-300 border-b border-gray-200">
                  <th class="px-5 py-3 text-left text-[10px] font-semibold text-gray-600 uppercase tracking-wider">
                    {{ $t('sales.product') }}
                  </th>
                  <th class="px-5 py-3 text-left text-[10px] font-semibold text-gray-600 uppercase tracking-wider">
                    {{ $t('projectInvestment.description') }}
                  </th>
                  <th class="px-5 py-3 text-center text-[10px] font-semibold text-gray-600 uppercase tracking-wider">
                    {{ $t('sales.quantity') }}
                  </th>
                  <th class="px-5 py-3 text-right text-[10px] font-semibold text-gray-600 uppercase tracking-wider">
                    {{ $t('ui.unitPrice') }}
                  </th>
                  <th class="px-5 py-3 text-right text-[10px] font-semibold text-gray-600 uppercase tracking-wider">
                    {{ $t('ui.amount') }}
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="item in viewingSale.items" :key="item.id" class="hover:bg-gray-50 transition-colors">
                  <td class="px-5 py-4">
                    <span class="text-[11px] font-medium text-indigo-700">
                      {{item.product?.title || $t('ui.unknownProduct')}}
                    </span>
                  </td>
                  <td class="px-5 py-4">
                    <span class="text-[11px] text-gray-600">
                      {{item.description ?? item.product?.brand ?? "—"}}
                    </span>
                    <span v-if="item.product?.sku" class="block text-xs text-gray-400 mt-0.5">SKU: 
                      {{item.product.sku}}
                    </span>
                  </td>
                  <td class="px-5 py-4 text-center text-[11px] text-gray-900">
                    {{ item.quantity }}
                  </td>
                  <td class="px-5 py-4 text-right text-[11px] text-gray-900">Rp. 
                    {{ formatPrice(item.unit_price) }}
                  </td>
                  <td class="px-5 py-4 text-right text-[11px] font-semibold text-gray-900">Rp.
                    {{formatPrice(item.quantity * item.unit_price,)}}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Financial Summary -->
          <div class="flex justify-end">
            <div class="w-72 space-y-2">
              <div class="flex justify-between items-center py-1">
                <span class="text-[12px] font-semibold text-gray-700">{{ $t('sales.subtotal') }}</span>
                <span class="text-[12px] font-bold text-gray-900">Rp.{{ formatPrice(calcViewSubtotal()) }}</span>
              </div>
              <div v-if="viewingSale.discount_amount > 0" class="flex justify-between items-center py-1 text-[12px]">
                <span class="text-gray-500">{{ $t('sales.discount') }}</span>
                <span class="text-red-600">- Rp.{{formatPrice(viewingSale.discount_amount)}}</span>
              </div>
              <div v-if="viewingSale.tax_type"
                class="flex justify-between items-center py-1.5 text-[12px] bg-amber-50 px-3 rounded">
                <span class="text-amber-700 font-medium">{{taxDisplayName(viewingSale.tax_type)}} ({{ viewingSale.tax_rate }}%)</span>
                <span class="text-amber-800 font-semibold">+ Rp.{{formatPrice(viewingSale.tax_amount)}}</span>
              </div>
              <div class="flex justify-between items-center py-2 border-t border-gray-200">
                <span class="text-[14px] font-bold text-gray-900">{{ $t('sales.grandTotal') }}</span>
                <span class="text-[14px] font-bold text-gray-900">Rp.{{formatPrice(viewingSale.grand_total || viewingSale.total_amount,)}}</span>
              </div>
            </div>
          </div>

          <!-- Notes / Payment Terms -->
          <div class="mb-8">
            <p class="text-md font-semibold text-gray-700 mb-2">
              {{ $t('ui.note') }}
            </p>
            <textarea id="invoiceNotes"
              class="w-full p-2 border border-gray-300 rounded focus:outline-none focus:border-blue-400 h-24 text-sm resize-y">
          {{ $t('ui.pleaseMakePaymentWithin30DaysThankYouForYourBusiness') }}</textarea>
          </div>

          <!-- Last Updated -->
          <div class="text-xs text-indigo-600 underline mt-3">
            {{ $t('ui.lastUpdatedBy') }}
            {{ viewingSale.user?.name || $t('ui.system') }} {{ $t('ui.on') }}
            {{ formatDateTimeLong(viewingSale.updated_at) }}
          </div>
        </div>
      </div>
    </div>

    <p v-if="isViewing && error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
      {{ $ui(error) }}
    </p>
    <!-- Invoice Detail Preview -->
    <div v-if="isViewing && viewingSale" class="card p-6 border-l-4 border-indigo-500">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h3 class="text-lg font-bold text-gray-900">
            {{ viewingSale.invoice_number }}
          </h3>
          <div class="flex items-center gap-3 mt-1">
            <span :class="getStatusBadgeClass(viewingSale.status)">{{ $label(viewingSale.status) }}</span>
            <span class="text-sm text-gray-500">{{
              formatDateLong(viewingSale.sale_date)
            }}</span>
          </div>
        </div>
        <div v-if="viewingSale.delivery"
          class="flex items-center gap-2 px-3 py-1.5 bg-teal-50 border border-teal-200 rounded-lg">
          <span class="text-xs bg-teal-100 text-teal-700 px-2 py-0.5 rounded font-medium">🚚 {{
            viewingSale.delivery.courier
            }}</span>
          <span class="text-sm text-gray-700 font-mono">{{
            viewingSale.delivery.tracking_number
          }}</span>
        </div>
      </div>

      <!-- Customer & Sale Info -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 md:gap-8 mb-6">
        <div>
          <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">
            {{ $t('sales.customer') }}
          </h4>
          <p class="text-base font-semibold text-gray-900">
            {{
              viewingSale.customer?.company ||
              viewingSale.customer_name
            }}
          </p>
          <p v-if="viewingSale.customer?.company" class="text-sm text-gray-600">
            {{ viewingSale.customer_name }}
          </p>
          <p v-if="viewingSale.customer_phone" class="text-sm text-gray-500 mt-1">
            📞 {{ viewingSale.customer_phone }}
          </p>
          <p v-if="viewingSale.customer_email" class="text-sm text-gray-500">
            ✉️ {{ viewingSale.customer_email }}
          </p>
          <p v-if="viewingSale.customer_address" class="text-sm text-gray-500 mt-1">
            📍 {{ viewingSale.customer_address }}
          </p>
        </div>
        <div>
          <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">
            {{ $t('ui.saleDetails') }}
          </h4>
          <div class="space-y-1 text-sm">
            <div class="flex justify-between">
              <span class="text-gray-500">{{ $t('sales.invoice') }}</span>
              <span class="font-medium text-gray-900">{{
                viewingSale.invoice_number
              }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">{{ $t('ui.referencePo') }}</span>
              <span class="font-medium text-gray-900">{{
                viewingSale.po_number || "-"
              }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">{{ $t('sales.date') }}</span>
              <span class="font-medium text-gray-900">{{
                formatDateLong(viewingSale.sale_date)
              }}</span>
            </div>
            <div v-if="viewingSale.warehouse" class="flex justify-between">
              <span class="text-gray-500">{{ $t('nav.warehouses') }}</span>
              <span class="font-medium text-gray-900">{{
                viewingSale.warehouse.name
              }}</span>
            </div>
            <div v-if="viewingSale.sales_person" class="flex justify-between">
              <span class="text-gray-500">{{ $t('labels.salesperson') }}</span>
              <span class="font-medium text-gray-900">{{
                viewingSale.sales_person?.name || "—"
              }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Items Table -->
      <div class="border border-gray-200 rounded-lg overflow-hidden mb-6">
        <table class="min-w-full">
          <thead>
            <tr class="bg-gray-50 border-b border-gray-200">
              <th class="px-5 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('sales.product') }}
              </th>
              <th class="px-5 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('projectInvestment.description') }}
              </th>
              <th class="px-5 py-3 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('sales.quantity') }}
              </th>
              <th class="px-5 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('ui.unitPrice') }}
              </th>
              <th class="px-5 py-3 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('sales.tax') }}
              </th>
              <th class="px-5 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">
                {{ $t('ui.amount') }}
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="item in viewingSale.items" :key="item.id" class="hover:bg-gray-50 transition-colors">
              <td class="px-5 py-4">
                <span class="text-sm font-medium text-indigo-700">{{
                  item.product?.title || $t('ui.unknownProduct')
                }}</span>
              </td>
              <td class="px-5 py-4">
                <span class="text-sm text-gray-600">{{
                  item.description ??
                  item.product?.brand ??
                  "—"
                }}</span>
                <span v-if="item.product?.sku" class="block text-xs text-gray-400 mt-0.5">SKU: {{ item.product.sku
                  }}</span>
              </td>
              <td class="px-5 py-4 text-center text-sm text-gray-900">
                {{ item.quantity }}
              </td>
              <td class="px-5 py-4 text-right text-sm text-gray-900">
                Rp. {{ formatPrice(item.unit_price) }}
              </td>
              <td class="px-5 py-4 text-center">
                <span v-if="viewingSale.tax_type"
                  class="text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded font-medium uppercase">{{
                  viewingSale.tax_type }}</span>
                <span v-else class="text-xs text-gray-400">—</span>
              </td>
              <td class="px-5 py-4 text-right text-sm font-semibold text-gray-900">
                Rp.
                {{
                  formatPrice(item.quantity * item.unit_price)
                }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Financial Summary -->
      <div class="flex justify-end">
        <div class="w-full sm:w-72 space-y-2">
          <div class="flex justify-between items-center py-1">
            <span class="text-sm font-semibold text-gray-700">{{ $t('sales.subtotal') }}</span>
            <span class="text-sm font-bold text-gray-900">Rp. {{ formatPrice(calcViewSubtotal()) }}</span>
          </div>
          <div v-if="viewingSale.discount_amount > 0" class="flex justify-between items-center py-1 text-sm">
            <span class="text-gray-500">{{ $t('sales.discount') }}</span>
            <span class="text-red-600">- Rp.
              {{ formatPrice(viewingSale.discount_amount) }}</span>
          </div>
          <div v-if="viewingSale.tax_type"
            class="flex justify-between items-center py-1.5 text-sm bg-amber-50 px-3 rounded">
            <span class="text-amber-700 font-medium">{{ taxDisplayName(viewingSale.tax_type) }} ({{
              viewingSale.tax_rate
            }}%)</span>
            <span class="text-amber-800 font-semibold">+ Rp.
              {{ formatPrice(viewingSale.tax_amount) }}</span>
          </div>
          <div class="flex justify-between items-center py-2 border-t border-gray-200">
            <span class="text-base font-bold text-gray-900">{{ $t('sales.grandTotal') }}</span>
            <span class="text-base font-bold text-gray-900">Rp.
              {{
                formatPrice(
                  viewingSale.grand_total ||
                  viewingSale.total_amount,
                )
              }}</span>
          </div>
          <div class="flex justify-between items-center py-3 border-t-2 border-gray-300">
            <span class="text-base font-bold text-gray-900">{{ $t('ui.balanceDue') }}</span>
            <span class="text-lg font-bold" :class="viewingSaleBalance > 0
                ? 'text-red-600'
                : 'text-green-600'
              ">
              Rp. {{ formatPrice(viewingSaleBalance) }}
            </span>
          </div>
        </div>
      </div>

      <!-- Last Updated -->
      <div class="text-xs text-indigo-600 underline mt-3">
        {{ $t('ui.lastUpdatedBy') }} {{ viewingSale.user?.name || $t('ui.system') }} {{ $t('ui.on') }}
        {{ formatDateTimeLong(viewingSale.updated_at) }}
      </div>
    </div>

    <form v-if="!isViewing" @submit.prevent="saveSale" class="space-y-6">
      <!-- Top Section: Customer & Email -->
      <div class="card p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <!-- Customer -->
          <div>
            <label class="block text-sm font-semibold text-indigo-700 mb-1">{{ $t('ui.customer') }}</label>
            <div class="flex gap-2">
              <select v-model="form.customer_id" @change="onCustomerSelect" class="input flex-1">
                <option value="">{{ $t('ui.chooseCustomer') }}</option>
                <option v-for="c in customerList" :key="c.id" :value="c.id">
                  {{
                    c.company
                      ? `${c.company} (${c.name})`
                      : c.name
                  }}
                </option>
              </select>
              <button type="button" @click="showCustomerModal = true"
                class="px-3 py-2 bg-indigo-50 text-indigo-600 rounded-lg hover:bg-indigo-100 text-sm font-medium whitespace-nowrap">
                +
              </button>
            </div>
          </div>
          <!-- Email -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('labels.email') }}</label>
            <input v-model="form.customer_email" type="email" :placeholder="$t('ui.enterEmail')" class="input" />
          </div>
          <!-- Customer Name -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.customerName') }}</label>
            <input v-model="form.customer_name" required class="input" :placeholder="$t('ui.customerName2')" />
          </div>
        </div>
      </div>

      <!-- Middle Section: Address, Dates, References -->
      <div class="card p-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
          <!-- Billing Address -->
          <div class="md:row-span-3">
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.billingAddress') }}</label>
            <textarea v-model="form.customer_address" rows="5" class="input"
              :placeholder="$t('ui.eGJalanIndonesiaBlkCNo22')"></textarea>
          </div>
          <!-- Transaction Date -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.transactionDate') }}</label>
            <input v-model="form.sale_date" type="date" required class="input" />
          </div>
          <!-- Transaction No -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.transactionNo') }}</label>
            <input v-model="form.invoice_number" class="input" :placeholder="$t('ui.auto')" />
          </div>
          <!-- Tag / Sales Person -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.referencePoNumber') }}</label>
            <input v-model="form.po_number" maxlength="255" class="input"
              :placeholder="$t('ui.customerPoNumberForTheInvoice')" />
          </div>
          <!-- Sales Person -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('labels.salesperson') }}</label>
            <select v-model="form.sales_person_id" class="input">
              <option value="">{{ $t('sales.none') }}</option>
              <option v-for="sp in salesPeople" :key="sp.id" :value="sp.id">
                {{ sp.name }}
              </option>
            </select>
          </div>
          <!-- Due Date -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.dueDate2') }}</label>
            <input v-model="form.due_date" type="date" class="input" />
          </div>
          <!-- Customer Phone -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('ui.customerPhone') }}</label>
            <input v-model="form.customer_phone" class="input" :placeholder="$t('ui.phoneNumber')" />
          </div>
          <!-- Warehouse -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ $t('nav.warehouses') }}</label>
            <select v-model="form.warehouse_id" class="input">
              <option value="">{{ $t('ui.selectWarehouse') }}</option>
              <option v-for="wh in warehouses" :key="wh.id" :value="wh.id">
                {{ wh.name }}
              </option>
            </select>
            <p v-if="stockNotice" role="status" class="mt-2 text-xs text-indigo-700">{{ stockNotice }}</p>
          </div>
        </div>

        <!-- Currency & Tax Toggle -->
        <div class="flex items-center justify-between mt-4 pt-4 border-t border-gray-100">
          <div class="flex items-center gap-4">
            <div>
              <label class="block text-xs font-medium text-gray-500 mb-1">{{ $t('ui.currency') }}</label>
              <select class="input w-24 text-sm">
                <option>IDR</option>
              </select>
            </div>
          </div>
          <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
            <input type="checkbox" v-model="priceIncludesTax"
              class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
            {{ $t('ui.priceIncludesTax') }}
          </label>
        </div>
      </div>

      <!-- Product Line Items Table -->
      <div class="card overflow-hidden">
        <div class="overflow-x-auto">
          <table class="min-w-full">
            <thead>
              <tr class="bg-gray-50 border-b border-gray-200">
                <th class="px-4 py-3 text-left text-xs font-semibold text-indigo-700 uppercase w-1/4">
                  {{ $t('sales.product') }}
                </th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">
                  {{ $t('projectInvestment.description') }}
                </th>
                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-600 uppercase w-20">
                  {{ $t('sales.quantity') }}
                </th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase w-24">
                  {{ $t('projectInvestment.materials.unit') }}
                </th>
                <th class="px-4 py-3 text-right text-xs font-semibold text-indigo-700 uppercase w-32">
                  {{ $t('ui.unitPrice2') }}
                </th>
                <th class="px-4 py-3 text-right text-xs font-semibold text-indigo-700 uppercase w-28">
                  {{ $t('sales.discount') }}
                </th>
                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-600 uppercase w-24">
                  {{ $t('sales.tax') }}
                </th>
                <th class="px-4 py-3 text-right text-xs font-semibold text-indigo-700 uppercase w-32">
                  {{ $t('ui.amount') }}
                </th>
                <th class="px-4 py-3 w-10"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="(item, index) in form.items" :key="index" class="hover:bg-blue-50/30 transition-colors">
                <td class="px-2 py-3">
                  <select v-model="item.product_id" @change="updatePrice(index)" required class="input text-xs">
                    <option value="">{{ $t('ui.selectProduct2') }}</option>
                    <option v-for="product in filteredProducts" :key="product.id" :value="product.id">
                      {{
                        product.title || product.name
                      }}
                      ({{ product.stock || 0 }})
                      {{ product.otherWarehouseLabel ? `— ${product.otherWarehouseLabel}` : '' }}
                    </option>
                  </select>
                </td>
                <td class="px-2 py-3">
                  <input v-model="item.description" type="text" class="input text-xs" :placeholder="$t('projectInvestment.description')" />
                </td>
                <td class="px-2 py-3">
                  <input v-model.number="item.quantity" type="number" min="1" required
                    class="input text-xs text-center" />
                </td>
                <td class="px-2 py-3">
                  <select v-model="item.unit" class="input text-xs">
                    <option value="pcs">{{ $t('ui.pcs') }}</option>
                    <option value="unit">{{ $t('projectInvestment.materials.unit') }}</option>
                    <option value="set">{{ $t('ui.set') }}</option>
                    <option value="box">{{ $t('ui.box') }}</option>
                  </select>
                </td>
                <td class="px-2 py-3">
                  <input v-model.number="item.unit_price" type="number" step="0.01" required
                    class="input text-xs text-right" />
                </td>
                <td class="px-2 py-3">
                  <input v-model.number="item.discount" type="number" step="0.01" class="input text-xs text-right"
                    placeholder="0" />
                </td>
                <td class="px-2 py-3 text-center">
                  <select v-model="item.tax_code" class="input text-xs">
                    <option value="">—</option>
                    <option v-for="tax in taxRates" :key="tax.id" :value="tax.code">
                      {{ tax.name }}
                    </option>
                  </select>
                </td>
                <td class="px-2 py-3 text-right">
                  <span class="text-sm font-semibold text-gray-900">Rp{{
                    formatPrice(getLineAmount(item))
                  }}</span>
                </td>
                <td class="px-2 py-3">
                  <button type="button" @click="removeLineItem(index)"
                    class="p-1 text-red-400 hover:text-red-600 hover:bg-red-50 rounded transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">
          <button type="button" @click="addLineItem"
            class="flex items-center gap-2 text-sm text-indigo-600 hover:text-indigo-800 font-medium transition-colors">
            <span class="text-lg">+</span> {{ $t('ui.addNewLine') }}
          </button>
        </div>
      </div>

      <!-- Bottom Section: Message/Memo + Summary -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Left: Message, Memo, Attachments -->
        <div class="space-y-4">
          <div class="card p-5">
            <label class="block text-sm font-semibold text-indigo-700 mb-2">{{ $t('ui.deliveryInformation') }}</label>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('deliveries.courier') }}</label>
                <select v-model="deliveryForm.courier" class="input">
                  <option value="">{{ $t('ui.selectCourier') }}</option>
                  <option value="JNE">JNE</option>
                  <option value="J&T">J&T</option>
                  <option value="SiCepat">SiCepat</option>
                  <option value="Ninja Express">
                    Ninja Express
                  </option>
                  <option value="AnterAja">AnterAja</option>
                  <option value="Pickup">{{ $t('ui.pickup') }}</option>
                  <option value="Other">{{ $t('labels.other') }}</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('deliveries.trackingNumber') }}</label>
                <input v-model="deliveryForm.tracking_number" class="input" :placeholder="$t('deliveries.trackingNumber')" />
              </div>
            </div>
          </div>
          <div class="card p-5">
            <label class="block text-sm font-semibold text-indigo-700 mb-2">{{ $t('ui.message') }}</label>
            <textarea v-model="form.notes" rows="3" class="input" :placeholder="$t('ui.message')"></textarea>
          </div>
          <div class="card p-5">
            <label class="block text-sm font-semibold text-gray-700 mb-2">Memo</label>
            <textarea v-model="form.memo" rows="2" class="input" placeholder="Memo"></textarea>
          </div>
        </div>

        <!-- Right: Financial Summary -->
        <div class="card p-5 space-y-3">
          <div class="flex justify-between items-center">
            <span class="text-sm font-semibold text-indigo-700">{{ $t('sales.subtotal') }}</span>
            <span class="text-sm font-bold text-gray-900">Rp{{ formatPrice(calculateTotal()) }}</span>
          </div>
          <!-- Discount per lines -->
          <div class="flex justify-between items-center text-sm">
            <span class="text-indigo-600">{{ $t('ui.discountPerLines') }}</span>
            <span class="text-indigo-600">Rp{{ formatPrice(calculateLineDiscounts()) }}</span>
          </div>
          <!-- Global Discount -->
          <div class="flex justify-between items-center gap-4">
            <span class="text-sm text-gray-600">{{ $t('sales.discount') }}</span>
            <div class="flex items-center gap-2">
              <select v-model="discountType" class="input w-16 text-sm py-1">
                <option value="%">%</option>
                <option value="fixed">Rp</option>
              </select>
              <input v-model.number="discountValue" type="number" step="0.01" class="input w-24 text-sm text-right py-1" placeholder="0" />
            </div>
            <span class="text-sm text-gray-900">Rp{{formatPrice(calculateGlobalDiscount())}}</span>
          </div>
          <!-- Tax -->
          <div v-if="form.tax_type" class="flex justify-between items-center py-1 text-sm bg-amber-50 px-3 rounded">
            <span class="text-amber-700 font-medium">{{ taxDisplayName(form.tax_type) }} ({{getSelectedTaxRate()}}%)</span>
            <span class="text-amber-800 font-semibold">+ Rp{{ formatPrice(calculateTax()) }}</span>
          </div>
          <div class="flex justify-between items-center gap-2">
            <label class="text-sm text-gray-600">{{ $t('ui.tax') }}</label>
            <select v-model="form.tax_type" class="input w-48 text-sm py-1">
              <option value="">{{ $t('sales.noTax') }}</option>
              <option v-for="tax in taxRates" :key="tax.id" :value="tax.code">
                {{ tax.name }} ({{ tax.rate }}%)
              </option>
            </select>
          </div>
          <div class="border-t border-gray-200 pt-3">
            <div class="flex justify-between items-center">
              <span class="text-base font-bold text-gray-900">{{ $t('sales.total') }}</span>
              <span class="text-base font-bold text-gray-900">Rp{{formatPrice(calculateGrandTotal())}}</span>
            </div>
          </div>
          <!-- Deposit checkbox -->
          <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
            <input type="checkbox" v-model="hasDeposit" class="rounded border-gray-300 text-indigo-600" />
            {{ $t('labels.deposit') }}
          </label>
          <div v-if="hasDeposit">
            <input v-model.number="depositAmount" type="number" step="0.01" class="input text-sm" :placeholder="$t('ui.depositAmount')" />
          </div>
          <div class="border-t-2 border-gray-300 pt-3">
            <div class="flex justify-between items-center">
              <span class="text-base font-bold text-indigo-700">{{ $t('ui.balanceDue') }}</span>
              <span class="text-lg font-bold text-indigo-700">Rp{{formatPrice(calculateBalanceDue())}}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Error -->
      <div v-if="error" class="bg-red-50 text-red-600 p-4 rounded-lg text-sm border border-red-200">
        {{ $ui(error) }}
      </div>

      <!-- Action Buttons -->
      <div class="flex justify-between items-center pb-6">
        <button v-if="isEditing && viewingSale" type="button" @click="deleteSale" class="text-sm text-red-500 hover:text-red-700 font-medium transition-colors">
          {{ $t('ui.deleteSale') }}
        </button>
        <div class="flex items-center gap-3 ml-auto">
          <button type="button" @click="$router.push({ name: 'Sales' })" class="btn-secondary px-6">
            {{ $t('common.cancel') }}
          </button>
          <button type="submit" :disabled="saving" class="px-8 py-3 bg-linear-to-r from-green-600 to-green-700 text-white rounded-lg hover:from-green-700 hover:to-green-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium disabled:opacity-50">
            {{saving ? $t('sales.saving') : isEditing ? $t('ui.update') : $t('ui.create')}}
          </button>
        </div>
      </div>
    </form>

    <!-- Quick Add Customer Modal -->
    <div v-if="showCustomerModal"
      class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-xl font-bold mb-4 bg-linear-to-r from-indigo-600 to-purple-600 bg-clip-text text-transparent">
          {{ $t('ui.quickAddCustomer') }}
        </h3>
        <form @submit.prevent="saveNewCustomer" class="space-y-3">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.customerName') }}</label>
            <input v-model="customerForm.name" required class="input" :placeholder="$t('ui.contactPersonName')" />
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.company') }}</label>
            <input v-model="customerForm.company" class="input" :placeholder="$t('ui.companyName')" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.phone') }}</label>
              <input v-model="customerForm.phone" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.email') }}</label>
              <input v-model="customerForm.email" type="email" class="input" />
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.address') }}</label>
            <textarea v-model="customerForm.address" rows="2" class="input"></textarea>
          </div>
          <div v-if="customerError" class="bg-red-50 text-red-600 p-2 rounded text-sm">
            {{ customerError }}
          </div>
          <div class="flex justify-end space-x-2 pt-3">
            <button type="button" @click="showCustomerModal = false" class="btn-secondary">
              {{ $t('common.cancel') }}
            </button>
            <button type="submit" :disabled="savingCustomer" class="btn-primary">
              {{ savingCustomer ? $t('sales.saving') : $t('ui.addCustomer') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Create Delivery Modal -->
    <div v-if="showDeliveryModal"
      class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-xl font-bold mb-4 text-teal-600">
          {{ $t('deliveries.createDelivery') }}
        </h3>

        <form @submit.prevent="createDelivery" class="space-y-4">
          <div class="p-3 bg-gray-50 rounded-lg">
            <p class="text-sm font-medium text-gray-700">
              {{ $t('ui.saleInformation') }}
            </p>
            <p class="text-sm text-gray-600">{{ $t('ui.invoice') }}
              <span class="font-semibold">{{viewingSale?.invoice_number}}</span>
            </p>
            <p class="text-sm text-gray-600">{{ $t('ui.customer2') }}
              <span class="font-semibold">{{viewingSale?.customer_name}}</span>
            </p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.courier') }}</label>
            <select v-model="deliveryModalForm.courier" required class="input">
              <option value="">{{ $t('ui.selectCourier') }}</option>
              <option value="JNE">JNE</option>
              <option value="J&T">J&T</option>
              <option value="SiCepat">SiCepat</option>
              <option value="Ninja Express">Ninja Express</option>
              <option value="AnterAja">AnterAja</option>
              <option value="Pickup">{{ $t('ui.pickup') }}</option>
              <option value="Other">{{ $t('labels.other') }}</option>
            </select>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('deliveries.trackingNumber') }}</label>
            <input v-model="deliveryModalForm.tracking_number" class="input" :placeholder="$t('ui.leaveEmptyToAutoGenerate')" />
            <p class="text-xs text-gray-500 mt-1">
              {{ $t('ui.willBeAutoGeneratedIfLeftEmpty') }}
            </p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.progress.notes') }}</label>
            <textarea v-model="deliveryModalForm.notes" rows="3" class="input"></textarea>
          </div>

          <div v-if="deliveryError" class="bg-red-50 text-red-600 p-2 rounded text-sm">
            {{ deliveryError }}
          </div>

          <div class="flex justify-end space-x-2 pt-3">
            <button type="button" @click="showDeliveryModal = false" class="btn-secondary">
              {{ $t('common.cancel') }}
            </button>
            <button type="submit" :disabled="savingDelivery" class="btn-primary">
              {{savingDelivery ? $t('ui.creating') : $t('deliveries.createDelivery')}}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
</div></template>

<script setup>
import { uiText, uiLocale } from '../../utils/uiText';

import { ref, computed, onMounted, nextTick, reactive, watch } from "vue";
import { printVueDocument } from "../../utils/printDocument";
import { printDeliveryNote } from "../../utils/printDeliveryNote";
import { useRouter, useRoute } from "vue-router";
import api from "../../services/api";
import { useI18n } from "vue-i18n";
import { useAuthStore } from "../../stores/auth";

const router = useRouter();
const route = useRoute();

const isEditing = computed(() => !!route.params.id);
const isViewing = computed(() => route.name === "SalesView");
const printing = ref(false);
const invoicePreview = ref(null);
const printingNote = ref(false);
const printShippingNote = async () => {
  printingNote.value = true;
  try { await printDeliveryNote(`sale-${viewingSale.value.id}`); }
  catch (error) { alert(error.message); }
  finally { printingNote.value = false; }
};

// Data lists
const products = ref([]);
const saleStockRows = ref([]);
const stockNotice = ref('');
const salesPeople = ref([]);
const warehouses = ref([]);
const customerList = ref([]);
const taxRates = ref([]);

// UI state
const saving = ref(false);
const error = ref("");
const showCustomerModal = ref(false);
const savingCustomer = ref(false);
const customerError = ref("");
const priceIncludesTax = ref(false);
const hasDeposit = ref(false);
const depositAmount = ref(0);
const discountType = ref("%");
const discountValue = ref(0);

// Delivery modal state
const showDeliveryModal = ref(false);
const savingDelivery = ref(false);
const deliveryError = ref("");

// View sale state (for invoice preview when editing)
const viewingSale = ref(null);

// Form
const form = ref({
  invoice_number: "",
  po_number: "",
  customer_id: "",
  customer_name: "",
  customer_email: "",
  customer_phone: "",
  customer_address: "",
  sales_person_id: "",
  warehouse_id: "",
  sale_date: new Date().toISOString().split("T")[0],
  due_date: "",
  status: "pending",
  notes: "",
  memo: "",
  tax_type: "",
  discount_amount: 0,
  items: [
    {
      product_id: "",
      quantity: 1,
      unit_price: 0,
      description: "",
      unit: "pcs",
      discount: 0,
      tax_code: "",
    },
  ],
});

const customerForm = ref({
  name: "",
  company: "",
  phone: "",
  email: "",
  address: "",
  npwp: "",
});

// Delivery form in the main form (for new sales)
const deliveryForm = ref({ courier: "", tracking_number: "" });

// Separate delivery form for the modal (when adding delivery to existing sale)
const deliveryModalForm = ref({ courier: "", tracking_number: "", notes: "" });

const salesWarehouseId = computed(() => Number(form.value.warehouse_id || warehouses.value.find(warehouse => warehouse.is_default)?.id || 0));
const warehouseQuantity = (productId, warehouseId) => saleStockRows.value.filter(row => Number(row.product_id || row.product?.id) === Number(productId) && Number(row.warehouse_id) === Number(warehouseId)).reduce((sum, row) => sum + Number(row.quantity || 0), 0);
const filteredProducts = computed(() => products.value.map(product => {
  const local = warehouseQuantity(product.id, salesWarehouseId.value);
  const others = saleStockRows.value.filter(row => Number(row.product_id || row.product?.id) === Number(product.id) && Number(row.warehouse_id) !== salesWarehouseId.value && Number(row.quantity) > 0);
  return { ...product, stock: local > 0 ? local : others.reduce((sum, row) => sum + Number(row.quantity), 0),
    otherWarehouseLabel: local <= 0 ? others.map(row => `${row.warehouse?.name || row.warehouse_id}: ${row.quantity}`).join(', ') : '' };
}));

// Helpers
const formatPrice = (price) =>
  new Intl.NumberFormat(uiLocale()).format(price || 0);

const taxDisplayName = (code) => {
  const names = { ppn: "PPN", pph23: "PPh 23" };
  return names[code] || code?.toUpperCase() || "";
};

const formatDateLong = (date) => {
  if (!date) return "—";
  return new Date(date).toLocaleDateString(uiLocale(), {
    day: "2-digit",
    month: "short",
    year: "numeric",
  });
};

const formatDateTimeLong = (date) => {
  if (!date) return "—";
  return new Date(date).toLocaleDateString(uiLocale(), {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
};

const getStatusBadgeClass = (status) => {
  const classes = {
    pending: "badge-warning",
    completed: "badge-success",
    cancelled: "badge-danger",
  };
  return classes[status] || "badge";
};

const getLineAmount = (item) => {
  const subtotal = (item.quantity || 0) * (item.unit_price || 0);
  return subtotal - (item.discount || 0);
};

const calculateTotal = () => {
  if (!form.value.items) return 0;
  return form.value.items.reduce(
    (sum, item) => sum + (item.quantity || 0) * (item.unit_price || 0),
    0,
  );
};

const calculateLineDiscounts = () => {
  if (!form.value.items) return 0;
  return form.value.items.reduce(
    (sum, item) => sum + (item.discount || 0),
    0,
  );
};

const calculateGlobalDiscount = () => {
  if (!discountValue.value) return 0;
  if (discountType.value === "%") {
    return Math.round(calculateTotal() * (discountValue.value / 100));
  }
  return discountValue.value;
};

const getSelectedTaxRate = () => {
  if (!form.value.tax_type) return 0;
  const tax = taxRates.value.find((t) => t.code === form.value.tax_type);
  return tax ? parseFloat(tax.rate) : 0;
};

const calculateTax = () => {
  const subtotal =
    calculateTotal() - calculateLineDiscounts() - calculateGlobalDiscount();
  const rate = getSelectedTaxRate();
  return Math.round(subtotal * (rate / 100));
};

const calculateGrandTotal = () => {
  const subtotal = calculateTotal();
  const lineDisc = calculateLineDiscounts();
  const globalDisc = calculateGlobalDiscount();
  const tax = calculateTax();
  return subtotal - lineDisc - globalDisc + tax;
};

const calculateBalanceDue = () => {
  return (
    calculateGrandTotal() -
    (hasDeposit.value ? depositAmount.value || 0 : 0)
  );
};

const calcViewSubtotal = () => {
  if (!viewingSale.value?.items) return 0;
  return viewingSale.value.items.reduce(
    (sum, item) => sum + item.quantity * item.unit_price,
    0,
  );
};

const viewingSaleBalance = computed(() => {
  if (!viewingSale.value) return 0;
  const total = Number(
    viewingSale.value.grand_total || viewingSale.value.total_amount || 0,
  );
  const paid = (viewingSale.value.payments || [])
    .filter((p) => p.status === "paid")
    .reduce((sum, p) => sum + Number(p.amount), 0);
  return Math.max(0, total - paid);
});

// Actions
const onCustomerSelect = () => {
  const cid = form.value.customer_id;
  if (!cid) return;
  const customer = customerList.value.find((c) => c.id == cid);
  if (customer) {
    form.value.customer_name = customer.name;
    form.value.customer_phone = customer.phone || "";
    form.value.customer_email = customer.email || "";
    form.value.customer_address = customer.address || "";
  }
};

const addLineItem = () => {
  form.value.items.push({
    product_id: "",
    quantity: 1,
    unit_price: 0,
    description: "",
    unit: "pcs",
    discount: 0,
    tax_code: "",
  });
};

const removeLineItem = (index) => {
  if (form.value.items.length > 1) form.value.items.splice(index, 1);
};

const updatePrice = (index) => {
  const product = products.value.find(
    (p) => p.id == form.value.items[index].product_id,
  );
  if (product) {
    form.value.items[index].unit_price = product.price;
    form.value.items[index].description = product.brand || "";
    const needed = new Map();
    for (const item of form.value.items) {
      if (item.product_id) needed.set(Number(item.product_id), (needed.get(Number(item.product_id)) || 0) + Number(item.quantity || 0));
    }
    const canSupply = warehouseId => [...needed].every(([id, quantity]) => {
      const reserved = isEditing.value && Number(viewingSale.value?.warehouse_id) === Number(warehouseId)
        ? (viewingSale.value?.items || []).filter(item => Number(item.product_id) === id).reduce((sum, item) => sum + Number(item.quantity), 0) : 0;
      return warehouseQuantity(id, warehouseId) + reserved >= quantity;
    });
    stockNotice.value = '';
    if (!canSupply(salesWarehouseId.value)) {
      const candidate = saleStockRows.value.find(row => Number(row.product_id || row.product?.id) === Number(product.id) && Number(row.quantity) > 0 && canSupply(row.warehouse_id));
      if (candidate) {
        form.value.warehouse_id = candidate.warehouse_id;
        stockNotice.value = uiText('installation.salesAutoWarehouse', { warehouse: candidate.warehouse?.name || candidate.warehouse_id });
      } else {
        stockNotice.value = uiText('installation.salesWarehouseConflict');
      }
    }
  }
};

const saveSale = async () => {
  if (isViewing.value) return;
  saving.value = true;
  error.value = "";
  try {
    const payload = {
      ...form.value,
      discount_amount:
        calculateLineDiscounts() + calculateGlobalDiscount(),
      delivery_info:
        isEditing.value ||
          deliveryForm.value.courier ||
          deliveryForm.value.tracking_number
          ? deliveryForm.value
          : null,
    };
    if (isEditing.value) {
      await api.put(`/sales/${route.params.id}`, payload);
    } else {
      await api.post("/sales", payload);
    }
    router.push({ name: 'Sales' });
  } catch (err) {
    error.value =
      Object.values(err.response?.data?.errors || {}).flat()[0] ||
      err.response?.data?.message ||
      uiText("Gagal menyimpan penjualan");
  } finally {
    saving.value = false;
  }
};

const deleteSale = async () => {
  if (!confirm(uiText("Yakin ingin menghapus penjualan ini?"))) return;
  try {
    await api.delete(`/sales/${route.params.id}`);
    router.push({ name: 'Sales' });
  } catch (err) {
    alert(err.response?.data?.message || uiText("Gagal menghapus penjualan"));
  }
};

const saveNewCustomer = async () => {
  savingCustomer.value = true;
  customerError.value = "";
  try {
    const response = await api.post("/customers", customerForm.value);
    customerList.value.push(response.data);
    form.value.customer_id = response.data.id;
    onCustomerSelect();
    showCustomerModal.value = false;
    customerForm.value = {
      name: "",
      company: "",
      phone: "",
      email: "",
      address: "",
      npwp: "",
    };
  } catch (err) {
    customerError.value =
      err.response?.data?.message || uiText("Gagal menambahkan pelanggan");
  } finally {
    savingCustomer.value = false;
  }
};

const openDeliveryModal = () => {
  deliveryModalForm.value = { courier: "", tracking_number: "", notes: "" };
  deliveryError.value = "";
  showDeliveryModal.value = true;
};

const createDelivery = async () => {
  savingDelivery.value = true;
  deliveryError.value = "";
  try {
    const payload = {
      sale_id: viewingSale.value.id,
      courier: deliveryModalForm.value.courier,
      notes: deliveryModalForm.value.notes,
    };
    if (deliveryModalForm.value.tracking_number) {
      payload.tracking_number = deliveryModalForm.value.tracking_number;
    }
    const response = await api.post("/deliveries", payload);
    showDeliveryModal.value = false;
    // Reload the sale to show updated delivery info
    await loadSale();
    alert(
      uiText('ui.shipmentCreatedTracking', { p0: response.data.tracking_number }),
    );
  } catch (err) {
    deliveryError.value =
      err.response?.data?.message || uiText("Gagal membuat pengiriman");
  } finally {
    savingDelivery.value = false;
  }
};

const exportExcel = async (saleId, invoiceNumber) => {
  try {
    const response = await api.get(`/sales/${saleId}/export`, {
      responseType: "blob",
    });
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement("a");
    link.href = url;
    link.setAttribute("download", `invoice_${invoiceNumber}.xlsx`);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  } catch (err) {
    alert(uiText("Gagal mengekspor berkas Excel"));
  }
};

const downloadPdf = async (saleId, invoiceNumber) => {
  try {
    const response = await api.get(`/sales/${saleId}/pdf`, {
      responseType: "blob",
    });
    const url = window.URL.createObjectURL(
      new Blob([response.data], { type: "application/pdf" }),
    );
    const link = document.createElement("a");
    link.href = url;
    link.setAttribute("download", `invoice_${invoiceNumber}.pdf`);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  } catch (err) {
    alert(uiText("Gagal mengunduh berkas PDF"));
  }
};

const printPdf = async (saleId, invoiceNumber) => {
  const printWindow = window.open("", "_blank");
  if (!printWindow) {
    alert(uiText("Izinkan jendela pop-up peramban untuk mencetak faktur PDF."));
    return;
  }
  printing.value = true;
  printWindow.document.title = uiText('ui.invoiceNumber', { p0: invoiceNumber });
  printWindow.document.body.textContent = uiText("Memuat tampilan cetak faktur...");
  try {
    await nextTick();
    if (printWindow.closed) return;
    const preview = invoicePreview.value;
    if (!preview) throw new Error('Invoice preview is unavailable');
    await printVueDocument(preview, {
      printWindow,
      title: uiText('ui.invoiceNumber', { p0: invoiceNumber }),
      pageSize: 'Letter',
      margin: '0',
      buttonLabel: uiText('Cetak Faktur'),
    });
  } catch (err) {
    printWindow.close();
    alert(
      err.response?.data?.message ||
      uiText("Gagal membuka tampilan cetak faktur."),
    );
  } finally {
    printing.value = false;
  }
};

// Load data
let productLoadId = 0;
const loadProducts = async () => {
  const requestId = ++productLoadId;
  try {
    const response = await api.get('/stock', { params: { for_sale: true, per_page: 1000 } });
    if (requestId !== productLoadId) return;
    saleStockRows.value = response.data.data || response.data || [];
    const indexed = new Map();
    for (const row of saleStockRows.value) if (row.product) indexed.set(row.product.id, row.product);
    products.value = [...indexed.values()];
  } catch (err) {
    console.error(err);
  }
};

watch(() => form.value.warehouse_id, () => { stockNotice.value = ''; }, { flush: 'sync' });

const loadSale = async () => {
  if (!route.params.id) return;
  try {
    const response = await api.get(`/sales/${route.params.id}`);
    const sale = response.data;
    // Store full sale data for invoice preview
    viewingSale.value = sale;
    deliveryForm.value = {
      courier: sale.delivery?.courier || "",
      tracking_number: sale.delivery?.tracking_number || "",
    };
    for (const item of sale.items || []) {
      if (
        item.product &&
        !products.value.some(
          (product) => product.id === item.product.id,
        )
      )
        products.value.push(item.product);
    }
    // Populate edit form
    form.value = {
      invoice_number: sale.invoice_number,
      po_number: sale.po_number || "",
      customer_id: sale.customer_id || "",
      customer_name: sale.customer_name,
      customer_email: sale.customer_email || "",
      customer_phone: sale.customer_phone || "",
      customer_address: sale.customer_address || "",
      sales_person_id: sale.sales_person_id || "",
      warehouse_id: sale.warehouse_id || "",
      sale_date: sale.sale_date?.slice(0, 10) || "",
      due_date: sale.due_date?.slice(0, 10) || "",
      status: sale.status,
      notes: sale.notes || "",
      memo: sale.memo || "",
      tax_type: sale.tax_type || "",
      discount_amount: sale.discount_amount || 0,
      items: (sale.items || []).map((item) => ({
        id: item.id,
        product_id: item.product_id,
        quantity: item.quantity,
        unit_price: parseFloat(item.unit_price),
        description: item.description ?? item.product?.brand ?? "",
        unit: item.unit || "pcs",
        discount: Number(item.discount || 0),
        tax_code: item.tax_code || "",
      })),
    };
    discountType.value = "fixed";
    discountValue.value = Math.max(
      0,
      Number(sale.discount_amount || 0) -
      form.value.items.reduce((sum, item) => sum + item.discount, 0),
    );
    if (!form.value.items.length) {
      form.value.items = [
        {
          product_id: "",
          quantity: 1,
          unit_price: 0,
          description: "",
          unit: "pcs",
          discount: 0,
          tax_code: "",
        },
      ];
    }
  } catch (err) {
    console.error(err);
    error.value = uiText("Gagal memuat data penjualan");
  }
};

const initializeGoodsForm = async () => {
  if (isViewing.value) {
    await loadSale();
    return;
  }
  await Promise.all([
    loadProducts(),
    api
      .get("/sales-people")
      .then((r) => (salesPeople.value = r.data))
      .catch(() => { }),
    api
      .get("/warehouses", { params: { per_page: 200 } })
      .then((r) => (warehouses.value = r.data.data || r.data || []))
      .catch(() => { }),
    api
      .get("/customers", { params: { all: true } })
      .then((r) => (customerList.value = r.data))
      .catch(() => { }),
    api
      .get("/tax-rates/active")
      .then((r) => (taxRates.value = r.data))
      .catch(() => {
        taxRates.value = [
          { id: 1, name: "PPN", code: "ppn", rate: "11.00" },
          { id: 2, name: "PPh 23", code: "pph23", rate: "2.00" },
        ];
      }),
  ]);
  if (isEditing.value) await loadSale();
};

// Separate draft state prevents mode switches from losing entered fields.
function createInvoiceDraft() {

const router = useRouter(), { t } = useI18n(), auth = useAuthStore();
const canCreate = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const customers = ref([]), salesPeople = ref([]), loading = ref(true), loadError = ref(''), saving = ref(false), error = ref(''), fieldErrors = ref([]);
const recipientMode = ref('existing');
let nextKey = 0;
const makeCharge = () => ({key: ++nextKey, description: '', amount: ''});
const due = new Date(); due.setDate(due.getDate() + 14);
const form = ref({customer_id: '', customer_name: '', customer_email: '', customer_phone: '', customer_address: '',
  sales_person_id: '', invoice_date: new Date().toLocaleDateString('en-CA'), due_date: due.toLocaleDateString('en-CA'), notes: '', items: [makeCharge()]});
const total = computed(() => form.value.items.reduce((sum, item) => sum + Number(item.amount || 0), 0));
const currency = amount => new Intl.NumberFormat(uiLocale(), {style: 'currency', currency: 'IDR'}).format(Number(amount || 0));
const addCharge = () => { if (form.value.items.length < 100) form.value.items.push(makeCharge()); };
const fillCustomer = () => {
  const customer = customers.value.find(row => row.id === Number(form.value.customer_id));
  for (const [field, source] of Object.entries({customer_name: 'name', customer_email: 'email', customer_phone: 'phone', customer_address: 'address'})) form.value[field] = customer?.[source] || '';
};
watch(recipientMode, () => { form.value.customer_id = ''; fillCustomer(); });
const loadOptions = async () => {
  loading.value = true; loadError.value = '';
  try {
    const [clients, people] = await Promise.all([api.get('/customers', {params: {all: true}}), api.get('/sales-people')]);
    customers.value = clients.data; salesPeople.value = people.data.filter(person => person.active);
  } catch { loadError.value = t('projectCreate.loadError'); }
  finally { loading.value = false; }
};
const submit = async () => {
  if (saving.value) return;
  saving.value = true; error.value = ''; fieldErrors.value = [];
  try {
    await api.post('/sales/non-product-invoices', {...form.value, customer_id: recipientMode.value === 'existing' ? form.value.customer_id : null,
      items: form.value.items.map(({description, amount}) => ({description, amount}))});
    await router.push({name: 'Sales'});
  } catch (failure) {
    error.value = failure.response?.data?.message || t('salesBilling.saveError');
    fieldErrors.value = [...new Set(Object.values(failure.response?.data?.errors || {}).flat())];
  } finally { saving.value = false; }
};

  return {t, canCreate, customers, salesPeople, loading, loadError, saving, error, fieldErrors, recipientMode, form, total, currency, addCharge, fillCustomer, loadOptions, submit};
}
const invoice = reactive(createInvoiceDraft());
const invoiceMode = computed(() => !isEditing.value && !isViewing.value && route.query.type === 'invoice');
const setTransactionKind = (kind) => {
  const query = {...route.query};
  if (kind === 'invoice') query.type = 'invoice'; else delete query.type;
  router.replace({name: 'SalesCreate', query});
};
const initializeEntryMode = async () => {
  if (invoiceMode.value) {
    if (invoice.canCreate) await invoice.loadOptions(); else invoice.loading = false;
  } else if (isEditing.value || isViewing.value || invoice.canCreate) {
    await initializeGoodsForm();
  }
};
watch(invoiceMode, initializeEntryMode);
onMounted(initializeEntryMode);

</script>

<style>
body {
  font-family: Arial, sans-serif;
  font-size: 14px;
  line-height: 1.6;
  color: #333;
}

.header {
  border-bottom: 2px solid #4f46e5;
}

.header h1 {
  color: #4f46e5;
  margin: 0;
  font-size: 28px;
}

.header p {
  margin: 5px 0;
  color: #666;
}

.invoice-info {
  margin-bottom: 30px;
}

.invoice-info table {
  width: 100%;
}

.invoice-info td {
  padding: 5px 0;
}

.invoice-info .label {
  font-weight: bold;
  width: 150px;
}

.items-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 20px;
}

.items-table th {
  background-color: #4f46e5;
  color: white;
  padding: 12px;
  text-align: left;
  font-weight: bold;
}

.items-table td {
  padding: 10px 12px;
  border-bottom: 1px solid #ddd;
}

.items-table tr:nth-child(even) {
  background-color: #f9f9f9;
}

.text-right {
  text-align: right;
}

.total-section {
  margin-top: 30px;
  text-align: right;
}

.total-row {
  margin: 5px 0;
  font-size: 16px;
}

.total-row.grand-total {
  font-size: 20px;
  font-weight: bold;
  color: #4f46e5;
  padding-top: 10px;
  border-top: 2px solid #4f46e5;
}

.footer {
  margin-top: 50px;
  text-align: center;
  font-size: 12px;
  color: #666;
  border-top: 1px solid #ddd;
  padding-top: 20px;
}
</style>
