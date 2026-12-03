<template>
  <div class="space-y-5" :class="{ 'form-page': formPage }">
    <!-- Header -->
    <div class="flex flex-wrap justify-between items-center gap-3">
      <div>
        <h2 v-if="!embedded" class="text-2xl font-bold bg-linear-to-r from-red-600 to-orange-600 bg-clip-text text-transparent">{{ $t('pageTitles.RMAs') }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ $t('ui.manageProductReturnsAndWarrantyClaims') }}</p>
      </div>
      <button @click="openFormPage()"
        class="px-6 py-3 bg-linear-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium">
        {{ $t('ui.newRma') }}
      </button>
    </div>

    <!-- Filters -->
    <div class="card p-4">
      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <input v-model="filters.search" @input="loadRMAs()" type="text" :placeholder="$t('rmaClaims.search')"
          class="input" />
        <select v-model="filters.status" @change="loadRMAs()" class="input">
          <option value="">{{ $t('sales.allStatus') }}</option>
          <option value="pending">{{ $t('labels.pending') }}</option>
          <option value="approved">{{ $t('labels.approved') }}</option>
          <option value="rejected">{{ $t('labels.rejected') }}</option>
          <option value="received">{{ $t('labels.received') }}</option>
          <option value="processed">{{ $t('labels.processed') }}</option>
          <option value="completed">{{ $t('labels.completed') }}</option>
        </select>
        <select v-model="filters.reason" @change="loadRMAs()" class="input">
          <option value="">{{ $t('ui.allReasons') }}</option>
          <option value="warranty_claim">{{ $t('labels.warranty_claim') }}</option>
          <option value="damaged_shipment">{{ $t('labels.damaged_shipment') }}</option>
          <option value="defective">{{ $t('labels.defective') }}</option>
          <option value="dead_on_arrival">DOA</option>
        </select>
      </div>
    </div>

    <!-- RMAs Table -->
    <div v-if="canInspect" class="card flex flex-wrap items-center gap-3 p-4">
      <p class="text-sm text-gray-600">{{ $t('bulkInspection.selection', { count: selectedInspectionIds.length }) }}</p>
      <button type="button" :disabled="!selectedInspectionIds.length || loading" @click="openBulkInspection" class="btn-primary disabled:opacity-50">{{ $t('bulkInspection.title') }}</button>
      <button v-if="selectedInspectionIds.length" type="button" @click="selectedInspectionIds = []" class="btn-secondary">{{ $t('bulkInspection.clear') }}</button>
      <p class="w-full text-xs text-gray-500">{{ $t('bulkInspection.selectionHelp') }}</p>
    </div>
    <div class="table-wrapper">
      <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">{{ $t('ui.rmaRecords') }}</h3>
      </div>

      <div v-if="loading" class="p-8 text-center">
        <p class="text-gray-600">{{ $t('common.loading') }}</p>
      </div>

      <div v-else class="overflow-x-auto">
      <table class="min-w-full">
        <thead class="table-header">
          <tr>
            <th v-if="canInspect" class="px-3 py-3"><input type="checkbox" :checked="allInspectionSelected" :indeterminate="someInspectionSelected && !allInspectionSelected" :disabled="!eligibleInspectionIds.length" @change="toggleInspectionPage" :aria-label="$t('bulkInspection.selectPage')" /></th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.rmaCode') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('sales.product') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('sales.customer') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('rmaClaims.warrantyDetails') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('claimForm.reason') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('claimForm.notes') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.condition') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.evidence') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.materials.status') }}</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ $t('sales.actions') }}</th>
          </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
          <tr v-for="rma in rmas.data" :key="rma.id" class="hover:bg-gray-50">
            <td v-if="canInspect" class="px-3 py-4"><input type="checkbox" :value="rma.id" v-model="selectedInspectionIds" :disabled="!isInspectable(rma) || (selectedInspectionIds.length >= 50 && !selectedInspectionIds.includes(rma.id))" :aria-label="$t('bulkInspection.selectRma', { code: rma.rma_code })" /></td>
            <td class="px-6 py-4 text-sm font-medium text-gray-900 whitespace-nowrap">
              {{ rma.rma_code }}
              <div class="mt-1 text-xs font-normal text-gray-500">{{ formatDate(rma.issue_date) }}</div>
            </td>
            <td class="px-6 py-4 text-sm text-gray-900 min-w-48">
              <div class="font-medium">{{ rma.product?.title || '-' }}</div>
              <div class="mt-1 text-xs text-gray-500">{{ $t('claimForm.serial') }}: <span class="font-mono">{{ rma.claim_summary?.serial_number || '-' }}</span></div>
              <div v-if="rma.returned_serial_number && rma.returned_serial_number !== rma.serial_number" class="mt-1 text-xs text-indigo-600">{{ $t('ui.replacementSerialNumber') }}: <span class="font-mono">{{ rma.serial_number }}</span></div>
              <div class="mt-1 text-xs text-gray-500">{{ $t('sales.quantity') }}: {{ rma.quantity }}</div>
            </td>
            <td class="px-6 py-4">
              <div class="text-sm font-medium text-gray-900">{{ rma.customer_name }}</div>
              <div class="text-xs text-gray-500">{{ rma.customer_contact }}</div>
              <div class="mt-2 text-xs text-gray-500 whitespace-nowrap">{{ $t('claimForm.invoice') }}: {{ rma.claim_summary?.invoice_number || '-' }}</div>
            </td>
            <td class="px-6 py-4 text-xs text-gray-600 min-w-48">
              <div class="font-medium">{{ $t('claimForm.tracking') }}</div>
              <div class="mt-1 break-all">{{ rma.claim_summary?.tracking_number || '-' }}</div>
              <div class="mt-3 font-medium">{{ $t('claimForm.expiry') }}</div>
              <div class="mt-1">{{ formatDate(rma.claim_summary?.coverage_end_date) }}</div>
            </td>
            <td class="px-6 py-4 text-sm text-gray-600">
              <ul v-if="rma.claim_details?.reasons?.length" class="min-w-48 space-y-3">
                <li v-for="(reason, index) in rma.claim_details.reasons" :key="index">
                  <span class="font-medium text-gray-900">{{ reason.code ? $t(`claimForm.${reason.code}`) : reason.label }}</span>
                  <p v-if="reason.details" class="mt-1 whitespace-pre-wrap wrap-break-words text-xs">{{ reason.details }}</p>
                </li>
              </ul>
              <span v-else class="capitalize">{{ $label(rma.reason) }}</span>
            </td>
            <td class="px-6 py-4 text-sm text-gray-600">
              <p class="min-w-48 max-w-xs whitespace-pre-wrap wrap-break-words">{{ rma.claim_details?.notes || '-' }}</p>
            </td>
            <td class="px-6 py-4 text-sm">
              <span v-if="rma.condition" :class="getConditionBadge(rma.condition)" class="capitalize">{{
                $label(rma.condition) }}</span>
              <span v-else class="text-gray-400">-</span>
            </td>
            <td class="px-6 py-4 text-sm">
              <button v-if="rma.evidence_files && rma.evidence_files.length" @click="viewEvidence(rma)"
                class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800 hover:bg-blue-200 transition-colors cursor-pointer">
                📎 {{ rma.evidence_files.length }} file{{ rma.evidence_files.length > 1 ? 's' : '' }}
              </button>
              <span v-else class="text-gray-400">-</span>
            </td>
            <td class="px-6 py-4">
              <span :class="getStatusBadge(rma.status)">{{ $label(rma.status) }}</span>
            </td>
            <td class="px-6 py-4 text-right text-sm space-x-2">
              <router-link v-if="rma.status !== 'rejected'" :to="{ name: 'RMAInspection', params: { id: rma.id } }" target="_blank" rel="noopener" class="text-green-600 hover:text-green-900">{{ $t('sales.actions') }}</router-link>
              <button @click="deleteRMA(rma.id)" class="text-red-600 hover:text-red-900">{{ $t('common.delete') }}</button>
            </td>
          </tr>
          <tr v-if="!rmas.data?.length"><td :colspan="canInspect ? 11 : 10" class="p-8 text-center text-gray-500">{{ $t('common.noData') }}</td></tr>
        </tbody>
      </table>
      </div>

      <!-- Pagination -->
      <div v-if="rmas.data?.length" class="px-6 py-4 bg-gray-50 flex justify-between">
        <p class="text-sm text-gray-700">{{ $t('sales.showing') }} {{ rmas.from }} {{ $t('ui.to') }} {{ rmas.to }} {{ $t('sales.of') }} {{ rmas.total }}</p>
        <div class="flex space-x-2">
          <button @click="loadRMAs(rmas.current_page - 1)" :disabled="!rmas.prev_page_url"
            class="btn-secondary disabled:opacity-50">{{ $t('sales.previous') }}</button>
          <button @click="loadRMAs(rmas.current_page + 1)" :disabled="!rmas.next_page_url"
            class="btn-secondary disabled:opacity-50">{{ $t('sales.next') }}</button>
        </div>
      </div>
    </div>

    <!-- Create Modal -->
    <div v-if="showModal" class="tab-form" :class="formPage ? 'mx-auto py-4 sm:py-8' : 'fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4'" @click.self="closeFormPage">
      <div class="bg-white rounded-xl p-5 sm:p-6 w-full overflow-y-auto shadow-md" :class="formPage ? '' : 'max-w-2xl max-h-[90dvh]'">
        <h3 class="text-2xl font-bold mb-6">{{ $t('ui.newLending2') }}</h3>
        <h3 class="text-2xl font-bold mb-6">{{ $t('ui.newRma2') }}</h3>

        <form @submit.prevent="saveRMA" class="space-y-4">
          <!-- Step 1: Select Sale -->
          <div class="p-4 bg-blue-50 rounded-lg">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ $t('ui.selectSaleWithWarrantyMsa') }}</label>
            <select v-model="form.sale_id" @change="onSaleSelect" required class="input">
              <option value="">{{ $t('ui.selectASale') }}</option>
              <option v-for="sale in sales" :key="sale.id" :value="sale.id">
                {{ sale.invoice_number }} - {{ sale.customer_name }} ({{ formatDate(sale.sale_date) }})
              </option>
            </select>
            <p class="text-xs text-gray-500 mt-1">{{ $t('ui.onlySalesWithActiveWarrantyOrMsaAreShown') }}</p>
          </div>

          <!-- Step 2: Select Products (multi-select with checkboxes) -->
          <div v-if="form.sale_id && saleItems.length" class="p-4 bg-gray-50 rounded-lg">
            <div class="flex justify-between items-center mb-2">
              <label class="block text-sm font-medium text-gray-700">{{ $t('ui.selectProducts') }} <span
                  class="text-gray-400 font-normal">{{ $t('ui.selectOneOrMore') }}</span></label>
              <button v-if="saleItems.length > 1" type="button" @click="toggleSelectAll"
                class="text-xs text-blue-600 hover:text-blue-800 font-medium">
                {{ allSelected ? $t('ui.cancelAll') : $t('ui.selectAll') }}
              </button>
            </div>
            <div class="space-y-2">
              <label v-for="item in saleItems" :key="item.id"
                class="flex items-center p-3 border rounded-lg cursor-pointer transition-all"
                :class="isProductSelected(item.product_id) ? 'bg-white border-blue-500 shadow-sm' : 'hover:bg-gray-100'">
                <input type="checkbox" :checked="isProductSelected(item.product_id)" @change="toggleProduct(item)"
                  class="mr-3 h-4 w-4 text-blue-600 rounded" />
                <div class="flex-1">
                  <span class="font-medium">{{ item.product?.title }}</span>
                  <span class="text-sm text-gray-500 ml-2">{{ $t('ui.qty') }} {{ item.quantity }})</span>
                </div>
                <!-- Inline eligibility indicator -->
                <span v-if="getProductEligibility(item.product_id)?.checked" class="ml-2">
                  <span v-if="getProductEligibility(item.product_id)?.valid" class="text-green-600 text-sm">✓</span>
                  <span v-else class="text-red-600 text-sm">✗</span>
                </span>
              </label>
            </div>
          </div>

          <!-- Per-product SN & Qty (for each selected product) -->
          <div v-if="selectedProducts.length" class="space-y-3">
            <div v-for="(sp, idx) in selectedProducts" :key="sp.product_id" class="p-4 rounded-lg border transition-all"
              :class="getProductCardClass(sp)">
              <div class="flex items-center justify-between mb-3">
                <h4 class="font-semibold text-gray-900">{{ sp.product_title }}</h4>
                <div class="flex items-center space-x-2">
                  <!-- Eligibility badge -->
                  <span v-if="sp.eligibility?.checked" class="text-xs px-2 py-0.5 rounded-full"
                    :class="sp.eligibility?.valid ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'">
                    {{ sp.eligibility?.valid ? $t('ui.eligible') : $t('ui.notEligible') }}
                  </span>
                  <span v-else class="text-xs text-gray-400">{{ $t('ui.checking') }}</span>
                </div>
              </div>

              <!-- Eligibility reason -->
              <p v-if="sp.eligibility?.reason" class="text-xs mb-3"
                :class="sp.eligibility?.valid ? 'text-green-600' : 'text-red-600'">
                {{ $label(sp.eligibility.reason) }}
              </p>

              <!-- Quantity -->
              <div class="mb-3">
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ $t('sales.quantity') }}</label>
                <input v-model.number="sp.quantity" type="number" :min="1" :max="sp.available_qty || 999" required
                  class="input text-sm" @input="updateSerialNumbersArray(sp)" />
                <p v-if="sp.available_qty !== null" class="text-xs text-gray-500 mt-0.5">
                  {{ $t('ui.max') }} {{ sp.available_qty }}
                  <span v-if="sp.existing_rma_qty > 0" class="text-orange-600">
                    {{ $t('ui.alreadyClaimed') }} {{ sp.existing_rma_qty }})
                  </span>
                </p>
              </div>

              <!-- Serial Numbers (multiple inputs based on quantity) -->
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">
                  {{ $t('ui.serialNumberSn') }}
                  <span v-if="sp.quantity > 1" class="text-gray-500 font-normal">({{ sp.quantity }} {{ $t('ui.units') }}</span>
                </label>
                <div class="space-y-2">
                  <div v-for="(sn, snIdx) in sp.serial_numbers" :key="snIdx" class="relative">
                    <div class="flex items-center gap-2">
                      <span v-if="sp.quantity > 1" class="text-xs text-gray-500 w-8">{{ snIdx + 1 }}.</span>
                      <div class="relative flex-1">
                        <input v-model="sp.serial_numbers[snIdx]" type="text" class="input text-sm pr-8 font-mono"
                          :placeholder="getSnPlaceholder(sp, snIdx)"
                          :required="sp.warranty_sns && sp.warranty_sns.length > 0 && sp.quantity === 1" />
                        <div class="absolute inset-y-0 right-0 pr-2 flex items-center pointer-events-none">
                          <span v-if="getSnStatusByIndex(sp, snIdx) === 'match'" class="text-green-600">✓</span>
                          <span v-else-if="getSnStatusByIndex(sp, snIdx) === 'mismatch'" class="text-red-600">✗</span>
                          <span v-else-if="getSnStatusByIndex(sp, snIdx) === 'no_sn'" class="text-gray-400">—</span>
                        </div>
                      </div>
                    </div>
                    <p v-if="sp.warranty_sns && sp.warranty_sns.length > 0 && sp.quantity === 1 && sp.serial_numbers[snIdx]" class="text-xs mt-0.5"
                      :class="getSnStatusByIndex(sp, snIdx) === 'match' ? 'text-green-600' : 'text-red-600'">
                      <span v-if="getSnStatusByIndex(sp, snIdx) === 'match'">{{ $t('ui.serialNumberMatches') }}</span>
                      <span v-else>{{ $t('ui.snTidakCocokDenganWarrantyTerdaftar') }}</span>
                    </p>
                    <p v-else-if="sp.warranty_sns && sp.warranty_sns.length > 0 && !sp.serial_numbers[snIdx]" class="text-xs mt-0.5 text-gray-500">
                      {{ $t('ui.validSns') }} {{ sp.warranty_sns.join(', ') }}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Shared form fields -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.customerName') }}</label>
              <input v-model="form.customer_name" required class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.customerContact') }}</label>
              <input v-model="form.customer_contact" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.reason2') }}</label>
              <select v-model="form.reason" required class="input">
                <option value="">{{ $t('ui.selectReason') }}</option>
                <option value="warranty_claim">{{ $t('labels.warranty_claim') }}</option>
                <option value="damaged_shipment">{{ $t('labels.damaged_shipment') }}</option>
                <option value="defective">{{ $t('labels.defective') }}</option>
                <option value="dead_on_arrival">{{ $t('labels.dead_on_arrival') }}</option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.reportedDate') }}</label>
              <input v-model="form.issue_date" type="date" required class="input" />
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.progress.notes') }}</label>
            <textarea v-model="form.notes" rows="3" class="input"></textarea>
          </div>

          <div class="p-4 bg-blue-50 rounded-lg border border-blue-200">
            <label class="flex items-center space-x-3 cursor-pointer">
              <input type="checkbox" v-model="form.replacement_requested" class="w-5 h-5 text-blue-600 rounded" />
              <div>
                <p class="font-medium text-gray-900">{{ $t('ui.requestProductReplacement') }}</p>
                <p class="text-sm text-gray-600">{{ $t('ui.checkThisIfCustomerRequestsProductReplacement') }}</p>
              </div>
            </label>
          </div>

          <!-- Evidence Upload -->
          <div class="p-4 bg-gray-50 rounded-lg border-2 border-dashed border-gray-300">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ $t('ui.evidenceBuktiOpsional') }}</label>
            <p class="text-xs text-gray-500 mb-3">{{ $t('ui.uploadFotoAtauDokumenSebagaiBuktiMax5FileMasingMasingMax5mbFormat') }}</p>

            <div @click="$refs.evidenceInput.click()" @dragover.prevent="dragOver = true" @dragleave="dragOver = false"
              @drop.prevent="handleFileDrop"
              class="border-2 border-dashed rounded-lg p-6 text-center cursor-pointer transition-all duration-200"
              :class="dragOver ? 'border-blue-500 bg-blue-50' : 'border-gray-300 hover:border-gray-400 hover:bg-gray-100'">
              <div class="text-gray-500">
                <svg class="mx-auto h-10 w-10 text-gray-400 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                <p class="text-sm">{{ $t('ui.klikAtauDragDropFileDiSini') }}</p>
                <p class="text-xs text-gray-400 mt-1">{{ evidenceFiles.length }}{{ $t('ui.text5Files') }}</p>
              </div>
            </div>
            <input ref="evidenceInput" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf"
              @change="handleFileSelect" class="hidden" />

            <!-- File Previews -->
            <div v-if="evidenceFiles.length" class="mt-3 space-y-2">
              <div v-for="(file, index) in evidenceFiles" :key="index"
                class="flex items-center justify-between p-2 bg-white rounded-lg border">
                <div class="flex items-center space-x-3 min-w-0">
                  <img v-if="file.preview && file.type.startsWith('image/')" :src="file.preview"
                    class="w-10 h-10 object-cover rounded shrink-0" />
                  <div v-else class="w-10 h-10 bg-red-100 rounded flex items-center justify-center shrink-0">
                    <span class="text-red-600 text-xs font-bold">{{ $t('sales.pdf') }}</span>
                  </div>
                  <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate">{{ file.name }}</p>
                    <p class="text-xs text-gray-500">{{ formatFileSize(file.size) }}</p>
                  </div>
                </div>
                <button type="button" @click="removeFile(index)"
                  class="text-red-500 hover:text-red-700 ml-2 shrink-0">
                  ✕
                </button>
              </div>
            </div>
          </div>

          <div v-if="error" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm">{{ $ui(error) }}</div>

          <!-- Submit info -->
          <div v-if="selectedProducts.length" class="bg-blue-50 text-blue-800 p-3 rounded-lg text-sm">
            📋 {{ selectedProducts.length }} {{ $t('ui.productsSelectedWillCreate') }} {{ selectedProducts.length }} {{ $t('labels.rma') }}
          </div>

          <div class="flex justify-end space-x-3 pt-4 border-t">
            <button type="button" @click="closeFormPage" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="saving || !canSubmit" class="btn-primary disabled:opacity-50">
              {{ saving ? $t('sales.saving') : `Create ${selectedProducts.length || ''} RMA` }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Condition Modal -->
    <div v-if="showConditionModal"
      class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md">
        <h3 class="text-xl font-bold mb-4">{{ $t('ui.selectItemCondition') }}</h3>
        <p class="text-sm text-gray-600 mb-4">{{ $t('ui.rma') }} {{ selectedRMA?.rma_code }}</p>

        <div class="space-y-3">
          <label class="flex items-center p-4 border rounded-lg cursor-pointer hover:bg-gray-50"
            :class="conditionForm.condition_level === 'working' ? 'border-green-500 bg-green-50' : 'border-gray-200'">
            <input v-model="conditionForm.condition_level" type="radio" value="working" class="mr-3" />
            <div>
              <p class="font-medium text-gray-900">{{ $t('ui.workingFunctional') }}</p>
              <p class="text-sm text-gray-500">{{ $t('ui.returnToNormalStockReadyForResale') }}</p>
            </div>
          </label>

          <label class="flex items-center p-4 border rounded-lg cursor-pointer hover:bg-gray-50"
            :class="conditionForm.condition_level === 'repairable' ? 'border-yellow-500 bg-yellow-50' : 'border-gray-200'">
            <input v-model="conditionForm.condition_level" type="radio" value="repairable" class="mr-3" />
            <div>
              <p class="font-medium text-gray-900">{{ $t('ui.repairable') }}</p>
              <p class="text-sm text-gray-500">{{ $t('ui.canBeFixedMoveToRmaWarehouse') }}</p>
            </div>
          </label>

          <label class="flex items-center p-4 border rounded-lg cursor-pointer hover:bg-gray-50"
            :class="conditionForm.condition_level === 'damaged_total' ? 'border-red-500 bg-red-50' : 'border-gray-200'">
            <input v-model="conditionForm.condition_level" type="radio" value="damaged_total" class="mr-3" />
            <div>
              <p class="font-medium text-gray-900">{{ $t('ui.damagedTotal') }}</p>
              <p class="text-sm text-gray-500">{{ $t('ui.cannotBeRepairedTotalLoss') }}</p>
            </div>
          </label>

          <label class="flex items-center p-4 border rounded-lg cursor-pointer hover:bg-gray-50"
            :class="conditionForm.condition_level === 'parts_only' ? 'border-gray-500 bg-gray-50' : 'border-gray-200'">
            <input v-model="conditionForm.condition_level" type="radio" value="parts_only" class="mr-3" />
            <div>
              <p class="font-medium text-gray-900">{{ $t('ui.partsOnly') }}</p>
              <p class="text-sm text-gray-500">{{ $t('ui.forSparePartsExtraction') }}</p>
            </div>
          </label>

          <div v-if="conditionForm.condition_level" class="mt-3">
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.additionalNotesOptional') }}</label>
            <textarea v-model="conditionForm.condition" rows="2" class="input w-full"
              :placeholder="$t('ui.eGScreenCrackedBatterySwollenEtc')"></textarea>
          </div>
        </div>

        <div class="flex justify-end space-x-3 mt-6 pt-4 border-t">
          <button type="button" @click="showConditionModal = false" class="btn-secondary">{{ $t('common.cancel') }}</button>
          <button @click="confirmReceived" :disabled="!canConfirmReceived || saving" class="btn-primary">
            {{ saving ? $t('ui.processing') : $t('ui.confirmReceipt') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Evidence Viewer Modal -->
    <div v-if="showEvidenceModal"
      class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-3xl max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
          <h3 class="text-xl font-bold">{{ $t('ui.evidenceBukti') }} {{ evidenceRMA?.rma_code }}</h3>
          <button @click="showEvidenceModal = false" class="text-gray-500 hover:text-gray-700 text-2xl">&times;</button>
        </div>

        <div v-if="evidenceLoading" class="p-8 text-center text-gray-500">{{ $t('ui.loadingEvidence') }}</div>

        <div v-else-if="evidenceItems.length" class="grid grid-cols-2 md:grid-cols-3 gap-4">
          <div v-for="(file, index) in evidenceItems" :key="index" class="border rounded-lg overflow-hidden">
            <div v-if="file.mime_type && file.mime_type.startsWith('image/')" class="aspect-square bg-gray-100">
              <img :src="file.url" :alt="file.original_name"
                class="w-full h-full object-cover cursor-pointer hover:opacity-90 transition"
                @click="openFileInNewTab(file.url)" />
            </div>
            <div v-else-if="file.mime_type && file.mime_type.startsWith('video/')" class="aspect-square bg-gray-100 flex items-center">
              <video :src="file.url" :aria-label="file.original_name" controls preload="metadata" class="w-full max-h-full"></video>
            </div>
            <div v-else
              class="aspect-square bg-red-50 flex items-center justify-center cursor-pointer hover:bg-red-100 transition"
              @click="openFileInNewTab(file.url)">
              <div class="text-center">
                <div class="text-4xl mb-2">📄</div>
                <p class="text-sm text-red-700 font-medium">{{ $t('sales.pdf') }}</p>
              </div>
            </div>
            <div class="p-2">
              <p class="text-xs text-gray-700 truncate font-medium">{{ file.original_name }}</p>
              <p class="text-xs text-gray-400">{{ formatFileSize(file.size) }}</p>
            </div>
          </div>
        </div>

        <div v-else class="p-8 text-center text-gray-500">{{ $t('ui.tidakAdaEvidence') }}</div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText, uiLocale } from '../../utils/uiText';

import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../services/api';
defineProps({embedded: {type: Boolean, default: false}});
import { useAuthStore } from '../../stores/auth';

const route = useRoute();
const formPage = computed(() => ['1', 'true'].includes(route.query.create));
const router = useRouter();
const authStore = useAuthStore();
const canInspect = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(authStore.user?.role));
const selectedInspectionIds = ref([]);
const isInspectable = rma => ['pending', 'approved', 'received'].includes(rma.status);
const eligibleInspectionIds = computed(() => (rmas.value.data || []).filter(isInspectable).map(rma => rma.id));
const allInspectionSelected = computed(() => eligibleInspectionIds.value.length > 0 && eligibleInspectionIds.value.every(id => selectedInspectionIds.value.includes(id)));
const someInspectionSelected = computed(() => eligibleInspectionIds.value.some(id => selectedInspectionIds.value.includes(id)));
const toggleInspectionPage = () => {
  selectedInspectionIds.value = allInspectionSelected.value
    ? selectedInspectionIds.value.filter(id => !eligibleInspectionIds.value.includes(id))
    : [...new Set([...selectedInspectionIds.value, ...eligibleInspectionIds.value])].slice(0, 50);
};
const openBulkInspection = () => router.push({ name: 'RMABulkInspection', query: { ids: selectedInspectionIds.value.join(',') } });
const rmas = ref({ data: [] });
const sales = ref([]);
const saleItems = ref([]);
const selectedProducts = ref([]); // Array of { product_id, product_title, serial_number, serial_numbers, quantity, warranty_sn, warranty_sns, available_qty, existing_rma_qty, eligibility }
const loading = ref(true);
const showModal = ref(false);
const showConditionModal = ref(false);
const showEvidenceModal = ref(false);
const selectedRMA = ref(null);
const saving = ref(false);
const error = ref('');
const dragOver = ref(false);
const evidenceFiles = ref([]);
const evidenceRMA = ref(null);
const evidenceItems = ref([]);
const evidenceLoading = ref(false);

const filters = ref({
  search: typeof route.query.search === 'string' ? route.query.search : '',
  status: '',
  reason: ''
});

const conditionForm = ref({
  condition_level: '',
  condition: ''
});

const form = ref({
  sale_id: '',
  customer_name: '',
  customer_contact: '',
  reason: '',
  issue_date: new Date().toISOString().split('T')[0],
  notes: '',
  replacement_requested: false,
});

// Check if all products are selected
const allSelected = computed(() => {
  return saleItems.value.length > 0 && selectedProducts.value.length === saleItems.value.length;
});

// Check if a product is selected
const isProductSelected = (productId) => {
  return selectedProducts.value.some(sp => sp.product_id === productId);
};

// Get eligibility for a product
const getProductEligibility = (productId) => {
  const sp = selectedProducts.value.find(s => s.product_id === productId);
  return sp?.eligibility || null;
};

// Update serial numbers array when quantity changes
const updateSerialNumbersArray = (sp) => {
  const qty = sp.quantity || 1;
  const currentLength = sp.serial_numbers?.length || 0;

  if (!sp.serial_numbers) {
    sp.serial_numbers = [];
  }

  if (qty > currentLength) {
    for (let i = currentLength; i < qty; i++) {
      sp.serial_numbers.push('');
    }
  } else if (qty < currentLength) {
    sp.serial_numbers = sp.serial_numbers.slice(0, qty);
  }
};

// Get SN match status for a specific index
const getSnStatusByIndex = (sp, index) => {
  const sn = sp.serial_numbers[index];
  if (!sn || !sn.trim()) return 'pending';
  
  // If multiple warranty SNs exist, check against all
  if (sp.warranty_sns && sp.warranty_sns.length > 0) {
    const matched = sp.warranty_sns.some(wsn => 
      wsn.trim().toLowerCase() === sn.trim().toLowerCase()
    );
    if (matched) return 'match';
    return 'mismatch';
  }
  
  // Single warranty SN fallback
  if (!sp.warranty_sn) return 'no_sn';
  if (sn.trim().toLowerCase() === sp.warranty_sn.trim().toLowerCase()) return 'match';
  return 'mismatch';
};

// Get placeholder text for SN input
const getSnPlaceholder = (sp, index) => {
  if (sp.warranty_sns && sp.warranty_sns.length > 0) {
    if (sp.quantity === 1 && sp.warranty_sns.length === 1) {
      return 'SN: ' + sp.warranty_sns[0];
    }
    return uiText("Masukkan salah satu SN yang valid");
  }
  return 'Masukkan SN unit #' + (index + 1);
};
const getSnStatus = (sp) => {
  if (!sp.warranty_sn) return 'no_sn';
  if (!sp.serial_number) return 'pending';
  if (sp.serial_number.trim().toLowerCase() === sp.warranty_sn.trim().toLowerCase()) return 'match';
  return 'mismatch';
};

// Get product card CSS class based on validation state
const getProductCardClass = (sp) => {
  if (!sp.eligibility?.checked) return 'border-gray-200 bg-gray-50';
  if (!sp.eligibility?.valid) return 'border-red-200 bg-red-50';
  
  if (sp.quantity === 1 && sp.warranty_sn) {
    if (getSnStatusByIndex(sp, 0) === 'mismatch') return 'border-orange-200 bg-orange-50';
    if (getSnStatusByIndex(sp, 0) === 'match') return 'border-green-200 bg-green-50';
  }
  
  return 'border-blue-200 bg-blue-50';
};

// Computed: can submit form
const canSubmit = computed(() => {
  if (!selectedProducts.value.length) return false;
  if (!form.value.reason) return false;

  // Check each selected product
  for (const sp of selectedProducts.value) {
    if (!sp.eligibility?.valid) return false;
    
    // Check serial numbers if warranty SNs exist and quantity = 1
    if (sp.warranty_sns && sp.warranty_sns.length > 0 && sp.quantity === 1) {
      const hasValidSn = sp.serial_numbers.some(sn => {
        if (!sn || !sn.trim()) return false;
        return sp.warranty_sns.some(wsn => 
          wsn.trim().toLowerCase() === sn.trim().toLowerCase()
        );
      });
      if (!hasValidSn) return false;
    }
    
    // For multiple quantities with warranty SNs
    if (sp.warranty_sns && sp.warranty_sns.length > 0 && sp.quantity > 1) {
      const validSnCount = sp.serial_numbers.filter(sn => {
        if (!sn || !sn.trim()) return false;
        return sp.warranty_sns.some(wsn => 
          wsn.trim().toLowerCase() === sn.trim().toLowerCase()
        );
      }).length;
      if (validSnCount < sp.quantity) return false;
    }
    
    // Qty must be valid
    if (sp.available_qty !== null && sp.quantity > sp.available_qty) return false;
    if (sp.available_qty !== null && sp.available_qty <= 0) return false;
    if (!sp.quantity || sp.quantity < 1) return false;
  }
  
  return true;
});

const formatDate = (date) => {
  if (!date) return '-';
  return new Date(date).toLocaleDateString(uiLocale());
};

const formatReason = (reason) => {
  return reason.replace(/_/g, ' ');
};

const formatFileSize = (bytes) => {
  if (!bytes) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};

const getStatusBadge = (status) => {
  const badges = {
    pending: 'badge-warning',
    approved: 'badge-info',
    rejected: 'badge-danger',
    received: 'badge-primary',
    processed: 'badge-success',
    completed: 'badge-success',
  };
  return badges[status] || 'badge';
};

const getConditionBadge = (condition) => {
  const badges = {
    working: 'badge-success',
    damaged: 'badge-warning',
    broken: 'badge-danger',
    parts_only: 'badge',
    other: 'badge-info',
  };
  return badges[condition] || 'badge';
};

const canConfirmReceived = computed(() => {
  return !!conditionForm.value.condition_level;
});

const loadRMAs = async (page = 1) => {
  loading.value = true;
  try {
    const response = await api.get('/rmas', { params: { page, ...filters.value } });
    rmas.value = response.data;
    const unavailable = (rmas.value.data || []).filter(rma => !isInspectable(rma)).map(rma => rma.id);
    selectedInspectionIds.value = selectedInspectionIds.value.filter(id => !unavailable.includes(id));
  } catch (err) {
    console.error(err);
  } finally {
    loading.value = false;
  }
};

const loadSalesWithWarranty = async () => {
  try {
    const response = await api.get('/rmas/sales-with-warranty');
    sales.value = response.data || [];
  } catch (err) {
    console.error('Gagal memuat penjualan:', err);
  }
};

const onSaleSelect = () => {
  selectedProducts.value = [];

  if (form.value.sale_id) {
    const sale = sales.value.find(s => s.id === parseInt(form.value.sale_id));
    if (sale) {
      saleItems.value = sale.items || [];
      form.value.customer_name = sale.customer_name || '';
      form.value.customer_contact = sale.customer_phone || sale.customer_email || '';
    }
  } else {
    saleItems.value = [];
  }
};

// Toggle product selection
const toggleProduct = async (item) => {
  const idx = selectedProducts.value.findIndex(sp => sp.product_id === item.product_id);

  if (idx >= 0) {
    // Deselect
    selectedProducts.value.splice(idx, 1);
  } else {
    // Select — add new entry and check eligibility
    const newProduct = {
      product_id: item.product_id,
      product_title: item.product?.title || `Produk #${item.product_id}`,
      serial_number: '',
      serial_numbers: [''],
      quantity: 1,
      warranty_sn: null,
      warranty_sns: [],
      available_qty: item.quantity,
      existing_rma_qty: 0,
      sale_item_qty: item.quantity,
      eligibility: { checked: false, valid: false, reason: uiText("Memeriksa...") },
    };
    selectedProducts.value.push(newProduct);

    // Check eligibility for this product
    await checkProductEligibility(newProduct);
  }
};

// Toggle select all
const toggleSelectAll = () => {
  if (allSelected.value) {
    selectedProducts.value = [];
  } else {
    // Select all not-yet-selected
    for (const item of saleItems.value) {
      if (!isProductSelected(item.product_id)) {
        toggleProduct(item);
      }
    }
  }
};

// Check eligibility for a specific product
const checkProductEligibility = async (sp) => {
  if (!form.value.sale_id || !sp.product_id) return;

  try {
    const response = await api.post('/rmas/check-eligibility', {
      sale_id: form.value.sale_id,
      product_id: sp.product_id,
    });

    sp.eligibility = { checked: true, ...response.data };
    sp.warranty_sn = response.data.warranty_serial_number || null;
    sp.warranty_sns = response.data.warranty_serial_numbers || [];

    if (response.data.available_quantity !== undefined) {
      sp.available_qty = response.data.available_quantity;
      sp.existing_rma_qty = response.data.existing_rma_quantity || 0;
      sp.sale_item_qty = response.data.sale_item_quantity || sp.sale_item_qty;
      sp.quantity = Math.min(1, response.data.available_quantity);
    }
  } catch (err) {
    sp.eligibility = { checked: true, valid: false, reason: uiText("Gagal memeriksa kelayakan") };
  }
};

const openFormPage = () => {
  window.open(`/dashboard/rmas?create=1`, '_blank');
};

const closeFormPage = () => {
  if (!formPage.value) {
    showModal.value = false;
    return;
  }
  if (window.opener) {
    window.close();
    window.setTimeout(() => {
      if (!window.closed) window.location.replace('/dashboard/rmas');
    }, 100);
    return;
  }
  window.location.replace('/dashboard/rmas');
};

const resetForm = () => {
  form.value = {
    sale_id: '',
    customer_name: '',
    customer_contact: '',
    reason: '',
    issue_date: new Date().toISOString().split('T')[0],
    notes: '',
    replacement_requested: false,
  };
  saleItems.value = [];
  selectedProducts.value = [];
  evidenceFiles.value = [];
  error.value = '';
};

// File handling
const handleFileSelect = (event) => {
  const files = Array.from(event.target.files);
  addFiles(files);
  event.target.value = '';
};

const handleFileDrop = (event) => {
  dragOver.value = false;
  const files = Array.from(event.dataTransfer.files);
  addFiles(files);
};

const addFiles = (files) => {
  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
  const maxSize = 5 * 1024 * 1024;

  for (const file of files) {
    if (evidenceFiles.value.length >= 5) {
      alert(uiText("Maksimal 5 file"));
      break;
    }
    if (!allowedTypes.includes(file.type)) {
      alert(uiText('ui.unsupportedFile', { p0: file.name }));
      continue;
    }
    if (file.size > maxSize) {
      alert(uiText('ui.fileTooLarge', { p0: file.name }));
      continue;
    }

    const fileObj = {
      file: file,
      name: file.name,
      size: file.size,
      type: file.type,
      preview: null,
    };

    if (file.type.startsWith('image/')) {
      fileObj.preview = URL.createObjectURL(file);
    }

    evidenceFiles.value.push(fileObj);
  }
};

const removeFile = (index) => {
  const file = evidenceFiles.value[index];
  if (file.preview) {
    URL.revokeObjectURL(file.preview);
  }
  evidenceFiles.value.splice(index, 1);
};

const saveRMA = async () => {
  saving.value = true;
  error.value = '';

  try {
    // Build items array with serial numbers
    const items = selectedProducts.value.map(sp => ({
      product_id: sp.product_id,
      product_title: sp.product_title,
      serial_number: sp.serial_numbers.filter(sn => sn && sn.trim()).join(','),
      quantity: sp.quantity,
    }));

    // Use FormData for file uploads
    const formData = new FormData();
    formData.append('sale_id', form.value.sale_id);
    formData.append('customer_name', form.value.customer_name);
    formData.append('customer_contact', form.value.customer_contact || '');
    formData.append('reason', form.value.reason);
    formData.append('issue_date', form.value.issue_date);
    formData.append('notes', form.value.notes || '');
    formData.append('replacement_requested', form.value.replacement_requested ? '1' : '0');
    formData.append('items', JSON.stringify(items));

    // Append evidence files
    for (const item of evidenceFiles.value) {
      formData.append('evidence[]', item.file);
    }

    const response = await api.post('/rmas/batch', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    // Show success with possible partial errors
    if (response.data.errors?.length) {
      alert(response.data.message);
    }
    if (formPage.value) {
      if (window.opener) {
        window.opener.postMessage({ type: 'admin-data-saved', resource: 'rmas' }, window.location.origin);
      }
      closeFormPage();
      return;
    }
    showModal.value = false;
    loadRMAs();
  } catch (err) {
    error.value = err.response?.data?.message || uiText("Gagal menyimpan RMA");
  } finally {
    saving.value = false;
  }
};

const approveRMA = async (rma) => {
  if (!confirm(uiText("Setujui RMA ini?"))) return;
  try {
    await api.put(`/rmas/${rma.id}`, { status: 'approved' });
    loadRMAs();
  } catch (err) {
    alert(uiText("Gagal menyetujui RMA"));
  }
};

const markReceived = (rma) => {
  selectedRMA.value = rma;
  conditionForm.value.condition_level = '';
  conditionForm.value.condition = '';
  showConditionModal.value = true;
};

const confirmReceived = async () => {
  saving.value = true;
  try {
    await api.post(`/rmas/${selectedRMA.value.id}/mark-received`, {
      condition_level: conditionForm.value.condition_level,
      condition: conditionForm.value.condition || ''
    });
    showConditionModal.value = false;
    loadRMAs();
  } catch (err) {
    const validationErrors = err.response?.data?.errors;
    const firstValidationError = validationErrors
      ? Object.values(validationErrors).flat()[0]
      : null;
    alert(firstValidationError || err.response?.data?.message || uiText("Gagal menandai sebagai diterima"));
  } finally {
    saving.value = false;
  }
};

const viewEvidence = async (rma) => {
  evidenceRMA.value = rma;
  evidenceItems.value = [];
  evidenceLoading.value = true;
  showEvidenceModal.value = true;

  try {
    const response = await api.get(`/rmas/${rma.id}/evidence`);
    evidenceItems.value = response.data;
  } catch (err) {
    console.error('Gagal memuat bukti:', err);
  } finally {
    evidenceLoading.value = false;
  }
};

const openFileInNewTab = (url) => {
  window.open(url, '_blank');
};

const deleteRMA = async (id) => {
  if (!confirm(uiText("Hapus RMA ini?"))) return;
  try {
    await api.delete(`/rmas/${id}`);
    loadRMAs();
  } catch (err) {
    alert(uiText("Gagal menghapus"));
  }
};

const refreshAfterInspection = () => {
  if (!formPage.value && !showModal.value && !showConditionModal.value && !showEvidenceModal.value) loadRMAs(rmas.value.current_page || 1);
};
const onListUpdated = (event) => {
  if (event.origin === window.location.origin && event.data?.type === 'admin-data-saved' && event.data.resource === 'rmas') {
    refreshAfterInspection();
  }
};
onMounted(() => {
  window.addEventListener('message', onListUpdated);
  window.addEventListener('focus', refreshAfterInspection);
  loadSalesWithWarranty();
  if (formPage.value) {
    resetForm();
    showModal.value = true;
    return;
  }
  loadRMAs();
});
onUnmounted(() => {
  window.removeEventListener('focus', refreshAfterInspection);
  window.removeEventListener('message', onListUpdated);
});
</script>

<style scoped>
.form-page > :not(.tab-form) {
  display: none !important;
}
</style>
