<template>
  <div class="space-y-5 min-w-0">
    <header class="flex flex-wrap items-start justify-between gap-4">
      <div><h2 class="text-2xl font-bold">{{ t('installation.title') }}</h2><p v-if="report" class="mt-1 text-sm text-gray-500">{{ report.project.project_code }} Â· {{ report.project.project_name }} Â· {{ report.project.client_name }}</p></div>
      <router-link :to="{ name: 'ProjectInvestmentDetail', params: { id: route.params.id } }" class="btn-secondary">{{ t('installation.back') }}</router-link>
    </header>
    <p v-if="loading && !report" role="status" class="card p-8">{{ t('common.loading') }}</p>
    <div v-if="error" role="alert" class="rounded-lg bg-red-50 p-4 text-red-700">{{ error }} <button v-if="!report" @click="retry" class="underline">{{ t('purchasePage.retry') }}</button></div>
    <p v-if="success" role="status" class="rounded-lg bg-green-50 p-4 text-green-700">{{ success }}</p>
    <template v-if="report">
      <div class="rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">{{ t('installation.registerHelp') }} <router-link to="/dashboard/deliveries" class="font-semibold underline">{{ t('nav.deliveries') }}</router-link> Â· <router-link to="/dashboard/purchases" class="font-semibold underline">{{ t('pageTitles.Purchases') }}</router-link></div>
      <p v-if="!canWrite" class="text-sm text-gray-500">{{ t('installation.readOnly') }}</p>
      <div v-if="canWrite && missingProjectSources.length" class="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-950 flex flex-wrap items-center justify-between gap-3">
        <div class="space-y-1 min-w-0 flex-1">
          <p class="font-semibold">{{ t('installation.missingSourcesTitle', { count: missingProjectSources.length }) }}</p>
          <p class="text-xs text-indigo-800 truncate">{{ missingProjectSources.map(s => `${s.name} (${number(s.quantity)} ${s.unit})`).join(' Â· ') }}</p>
        </div>
        <button type="button" @click="loadMissingSourcesIntoPreview" :disabled="saving" class="btn-primary text-xs whitespace-nowrap">
          {{ t('installation.loadMissingSources', { count: missingProjectSources.length }) }}
        </button>
      </div>
      <p v-if="report.lines.some(line => Number(line.budget) === 0)" class="rounded-lg bg-amber-50 p-4 text-sm text-amber-800">{{ t('installation.zeroBudgetHelp') }}</p>
      <nav class="flex gap-2 border-b border-gray-200 overflow-x-auto" :aria-label="t('installation.title')">
        <button v-for="tab in ['report', 'budget', 'requests', 'journal', 'adjustments']" :key="tab" type="button" :disabled="saving" @click="activeTab = tab" :aria-current="activeTab === tab ? 'page' : undefined" :class="activeTab === tab ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500'" class="border-b-2 px-5 py-3 whitespace-nowrap font-medium">{{ t(`installation.tabs.${tab}`) }}</button>
      </nav>
      <div v-if="isRequestsTab && canWrite" class="card p-4 space-y-2">
        <label class="block text-sm font-medium">{{ t('projectFinance.route') }}<select v-model="requestRoute" name="funding_route" class="input mt-1"><option value="expense">{{ t('projectFinance.viaExpense') }}</option><option value="purchase">{{ t('projectFinance.viaPurchase') }}</option></select></label>
        <p class="text-xs text-gray-500">{{ t('projectFinance.routeHelp') }}</p>
        <router-link v-if="requestRoute === 'purchase'" :to="{ name: 'Purchases', query: { type: 'request' } }" class="text-sm text-indigo-600 underline">{{ t('projectFinance.openRequests') }}</router-link>
      </div>

      <InstallationAdjustments v-if="activeTab === 'adjustments'" :report="report" :base-url="base()" :can-write="canWrite" @saved="refreshReport" />
      <div v-if="activeTab === 'report'" class="space-y-5">
        <div class="flex justify-end"><button @click="refreshReport" :disabled="loading || saving" class="btn-secondary">{{ t('ui.update') }}</button></div>
        <div v-if="!report.lines.length" class="card p-6 space-y-3"><p>{{ t('installation.empty') }}</p><button v-if="canWrite" @click="activeTab = 'budget'" class="btn-primary">{{ t('installation.addLine') }}</button></div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <div v-for="key in moneyCards" :key="key" class="card p-4"><p class="text-sm text-gray-500">{{ t(`installation.summary.${key}`) }}</p><p class="mt-2 text-xl font-bold" :class="Number(report.summary[key]) < 0 ? 'text-red-600' : 'text-gray-900'">{{ currency(report.summary[key]) }}</p></div>
        </div>
        <div class="card p-5 space-y-4">
          <h3 class="font-semibold">{{ t('installation.stageProgress') }}</h3>
          <div v-for="stage in ['delivery', 'installation', 'testing', 'cost', 'billing']" :key="stage">
            <div class="flex justify-between text-sm mb-1"><span>{{ t(`installation.progress.${stage}`) }}</span><strong>{{ number(report.summary[`${stage}_progress`]) }}%</strong></div>
            <div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-indigo-500" :style="{width: `${report.summary[`${stage}_progress`]}%`}"></div></div>
          </div>
          <p class="text-xs text-gray-500">{{ t('installation.progressHelp') }}</p>
          <p v-if="report.summary.installation_progress_source === 'project_summary'" class="text-sm text-blue-700">{{ t('installation.summaryProgressHelp', {percent: number(report.summary.installation_progress)}) }}</p>
        </div>
        <div class="card p-5 space-y-4">
          <div class="grid sm:grid-cols-2 gap-4"><div><p class="text-sm text-gray-500">{{ t('installation.billingEstimate') }}</p><p class="mt-1 text-2xl font-bold text-indigo-700">{{ currency(report.summary.billing_estimate) }}</p></div><div class="text-sm text-gray-600"><p>{{ t('installation.billingBase') }}: {{ currency(report.summary.billing_base) }}</p><p class="mt-2">{{ t('installation.billingHelp') }}</p></div></div>
          <form @submit.prevent="saveWeights" class="border-t pt-4 space-y-3">
            <h4 class="font-medium">{{ t('installation.weights') }}</h4>
            <div class="grid gap-3 sm:grid-cols-3"><label v-for="stage in ['delivery', 'installation', 'testing']" :key="stage" class="text-sm">{{ t(`installation.progress.${stage}`) }} (%)<input v-model.number="weights[stage]" :name="`weight_${stage}`" :disabled="!canWrite" type="number" min="0" max="100" step="0.01" required class="input mt-1" /></label></div>
            <p class="text-xs text-gray-500">{{ t('installation.weightsHelp') }}</p>
            <p :class="Math.abs(weightTotal - 100) > 0.001 ? 'text-red-700' : 'text-gray-600'" class="text-sm">{{ t('installation.weightTotal', {total: number(weightTotal)}) }}</p>
            <p v-if="weightsDirty" class="text-xs text-amber-700">{{ t('installation.unsavedWeights') }}</p>
            <p v-if="Number(weights.installation) + Number(weights.testing) <= 0" class="text-xs text-red-700">{{ t('installation.serviceWeightRequired') }}</p>
            <button v-if="canWrite" :disabled="saving || Math.abs(weightTotal - 100) > 0.001 || weights.installation + weights.testing <= 0" class="btn-primary disabled:opacity-40">{{ t('common.save') }}</button>
          </form>
        </div>
        <p class="text-xs text-gray-500">{{ t('installation.progressSourceHelp') }}</p><div class="table-wrapper"><div class="card-header font-semibold">{{ t('installation.quantities') }}</div><div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-3 text-left">{{ t('installation.item') }}</th><th v-for="key in quantityColumns" :key="key" class="p-3 text-right whitespace-nowrap">{{ t(`installation.quantity.${key}`) }}</th></tr></thead><tbody class="divide-y bg-white"><tr v-for="line in report.lines" :key="line.id"><td class="p-3">{{ line.name }} ({{ line.unit }})</td><td v-for="key in quantityColumns" :key="key" class="p-3 text-right">{{ number(line[key]) }}</td></tr></tbody></table></div></div>
      </div>

      <div v-if="activeTab === 'budget'" class="space-y-5">
        <div v-if="canWrite" class="card p-5 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="font-semibold">{{ t(report.lines.length ? 'installation.importAppendTitle' : 'installation.importTitle') }}</span>
            <div class="flex flex-wrap gap-2">
              <button v-if="missingProjectSources.length" type="button" @click="loadMissingSourcesIntoPreview" :disabled="saving" class="btn-secondary text-xs">{{ t('installation.loadMissingSources', { count: missingProjectSources.length }) }}</button>
              <button type="button" @click="downloadBudgetTemplate" :disabled="saving" class="btn-secondary text-xs">{{ t('installation.downloadBudgetTemplate') }}</button>
            </div>
          </div>
          <input type="file" accept=".xlsx" @change="readBudgetFile" :disabled="saving" :aria-label="t('installation.importTitle')" class="block text-sm font-normal" />
          <p class="text-xs text-gray-500">{{ t(report.lines.length ? 'installation.importAppendHelp' : 'installation.importHelp') }}</p>
          <p v-if="importSkippedCount > 0" class="text-xs text-blue-700">{{ t('installation.importSkippedExisting', { count: importSkippedCount }) }}</p>
          <template v-if="importLines.length">
            <p class="text-sm">{{ t('installation.importPreview', { count: importLines.length }) }}</p>
            <div class="overflow-x-auto"><table class="min-w-full text-xs"><thead><tr><th>{{ t('installation.item') }}</th><th>{{ t('sales.quantity') }}</th><th>{{ t('installation.unit') }}</th><th v-for="field in priceFields" :key="field">{{ t(`installation.${field}`) }}</th><th></th></tr></thead><tbody><tr v-for="(line, index) in importLines" :key="index" :class="Number(line.material_cost) + Number(line.service_cost) <= 0 ? 'bg-amber-50' : ''"><td class="p-1"><input v-model="line.name" :aria-label="t('installation.item')" maxlength="255" class="input min-w-48" /></td><td class="p-1"><input v-model.number="line.quantity" :aria-label="t('sales.quantity')" type="number" min="0.001" step="0.001" class="input min-w-24" /></td><td class="p-1"><input v-model="line.unit" :aria-label="t('installation.unit')" maxlength="30" class="input min-w-24" /></td><td v-for="field in priceFields" :key="field" class="p-1"><input v-model.number="line[field]" :aria-label="t(`installation.${field}`)" type="number" min="0" step="0.01" class="input min-w-32" /></td><td class="p-1"><button @click="importLines.splice(index, 1)" class="text-red-600">{{ t('common.delete') }}</button></td></tr></tbody></table></div>
            <div class="flex gap-3"><button @click="importBudget" :disabled="saving || !importValid" class="btn-primary disabled:opacity-40">{{ t('installation.importSave') }}</button><button @click="importLines = []" class="btn-secondary">{{ t('common.cancel') }}</button></div>
          </template>
        </div>
        <form v-if="canWrite" @submit.prevent="saveLine" class="card p-5 space-y-4" data-testid="budget-form">
          <h3 class="font-semibold">{{ t(editingLine ? 'installation.editLine' : 'installation.addLine') }}</h3>
          <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="text-sm sm:col-span-2">{{ t('installation.item') }}<input v-model="lineForm.name" name="name" required maxlength="255" class="input mt-1" /></label>
            <label class="text-sm">{{ t('sales.quantity') }}<input v-model.number="lineForm.quantity" name="quantity" type="number" min="0.001" max="1000000" step="0.001" required class="input mt-1" /></label>
            <label class="text-sm">{{ t('installation.unit') }}<input v-model="lineForm.unit" name="unit" required maxlength="30" class="input mt-1" /></label>
            <label v-for="field in priceFields" :key="field" class="text-sm">{{ t(`installation.${field}`) }}<input v-model.number="lineForm[field]" :name="field" type="number" min="0" max="9999999999.99" step="0.01" required class="input mt-1" /></label>
          </div>
          <label class="block text-sm">{{ t('projectInvestment.progress.notes') }}<textarea v-model="lineForm.notes" name="notes" maxlength="5000" class="input mt-1" rows="2"></textarea></label>
          <p class="text-xs text-gray-500">{{ t('installation.budgetHelp') }}</p>
          <div class="flex gap-3"><button :disabled="saving" class="btn-primary disabled:opacity-40">{{ t('common.save') }}</button><button v-if="editingLine" type="button" @click="resetLine" class="btn-secondary">{{ t('common.cancel') }}</button></div>
        </form>
        <div class="table-wrapper"><div class="card-header font-semibold">{{ t('installation.tabs.budget') }}</div><div class="overflow-x-auto">
          <table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-3 text-left">{{ t('installation.item') }}</th><th class="p-3 text-right">{{ t('sales.quantity') }}</th><th v-for="field in priceFields" :key="field" class="p-3 text-right whitespace-nowrap">{{ t(`installation.${field}`) }}</th><th class="p-3 text-right">{{ t('installation.summary.budget') }}</th><th class="p-3 text-right">{{ t('installation.summary.quotation') }}</th><th class="p-3 text-left">{{ t('installation.progressSource') }}</th><th class="p-3 text-right">{{ t('sales.actions') }}</th></tr></thead>
            <tbody class="divide-y bg-white"><tr v-for="line in report.lines" :key="line.id"><td class="p-3 font-medium">{{ line.name }}<p class="text-xs font-normal text-gray-500">{{ line.notes }}</p></td><td class="p-3 text-right whitespace-nowrap">{{ number(line.quantity) }} {{ line.unit }}</td><td v-for="field in priceFields" :key="field" class="p-3 text-right whitespace-nowrap">{{ currency(line[field]) }}</td><td class="p-3 text-right whitespace-nowrap">{{ currency(line.budget) }}</td><td class="p-3 text-right whitespace-nowrap">{{ currency(line.quotation) }}</td><td class="p-3 min-w-64"><select :value="line.source_mode || 'auto'" @change="setProgressSource(line, $event.target.value)" :disabled="!canWrite || saving" :aria-label="t('installation.progressSource')" class="input text-xs"><option value="auto">{{ t('installation.sourceAuto') }}</option><option value="manual">{{ t('installation.sourceManual') }}</option><option v-for="source in report.progress_sources || []" :key="source.key" :value="source.key">{{ source.name }} ({{ number(source.quantity) }} {{ source.unit }}) ? {{ source.key.startsWith('material-') ? t('projectInvestment.tabs.materials') : t('projectInvestment.tabs.items') }}</option></select><p class="mt-1 text-xs" :class="line.resolved_source ? 'text-blue-700' : 'text-gray-500'">{{ line.resolved_source ? t('installation.sourceLinked', {name: line.resolved_source.name}) : t('installation.sourceUnlinked') }}</p></td><td class="p-3 text-right whitespace-nowrap"><template v-if="canWrite && !line.entries_count && !line.adjustments_count"><button @click="editLine(line)" class="text-indigo-600 mr-3">{{ t('common.edit') }}</button><button @click="deleteLine(line)" class="text-red-600">{{ t('common.delete') }}</button></template><span v-else class="text-xs text-gray-500">{{ t('installation.locked') }}</span></td></tr><tr v-if="!report.lines.length"><td colspan="10" class="p-8 text-center text-gray-500">{{ t('installation.empty') }}</td></tr></tbody>
          </table>
        </div></div>
      </div>

      <div v-if="['requests', 'journal'].includes(activeTab)" :key="activeTab" class="space-y-5">
        <p class="text-sm text-gray-600">{{ t(isRequestsTab ? 'installation.requestsHelp' : 'installation.realizationHelp') }}</p>
        <div v-if="canWrite && report.lines.length" class="card p-5 space-y-3" data-testid="entry-import-card">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 class="font-semibold">{{ t(isRequestsTab ? 'installation.importRequestsTitle' : 'installation.importEntriesTitle') }}</h3>
              <p class="mt-1 text-xs text-gray-500">{{ t(isRequestsTab ? 'installation.importRequestsHelp' : 'installation.importRealizationHelp') }}</p>
              <p v-if="!isRequestsTab" class="mt-2 text-xs text-indigo-700">{{ t('installation.deliveryImportHint') }}</p>
            </div>
            <button type="button" @click="downloadEntriesTemplate" :disabled="saving" class="btn-secondary text-xs whitespace-nowrap">{{ t('installation.downloadEntriesTemplate') }}</button>
          </div>
          <input type="file" accept=".xlsx" @change="readEntriesFile" :disabled="saving" :aria-label="t(isRequestsTab ? 'installation.importRequestsTitle' : 'installation.importEntriesTitle')" class="block text-sm" />
          <p v-if="otherImportedCount" class="text-sm text-indigo-700">{{ t('installation.otherImportedRows', { count: otherImportedCount }) }} <button type="button" :disabled="saving" @click="activeTab = isRequestsTab ? 'journal' : 'requests'" class="underline font-medium">{{ t(isRequestsTab ? 'installation.tabs.journal' : 'installation.tabs.requests') }}</button></p>
          <template v-if="visibleImportedEntries.length">
            <p class="text-sm font-medium">{{ t('installation.importEntriesPreview', { count: visibleImportedEntries.length }) }}</p>
            <div class="overflow-x-auto">
              <table class="min-w-full text-xs">
                <thead class="table-header">
                  <tr>
                    <th class="p-2 text-left">{{ t('installation.item') }}</th>
                    <th class="p-2 text-left">{{ t('installation.activity') }}</th>
                    <th class="p-2 text-left">{{ t('sales.date') }}</th>
                    <th class="p-2 text-left">{{ t('installation.category') }}</th>
                    <th class="p-2 text-left">{{ t('sales.quantity') }}</th>
                    <th class="p-2 text-left">{{ t('ui.amount') }}</th>
                    <th class="p-2 text-left">{{ t('installation.reference') }}</th>
                    <th class="p-2 text-left">{{ t('projectInvestment.progress.notes') }}</th>
                    <th class="p-2"></th>
                  </tr>
                </thead>
                <tbody class="divide-y">
                  <tr v-for="row in visibleImportedEntries" :key="importEntriesList.indexOf(row)" :class="isImportedEntryValid(row) ? '' : 'bg-red-50'">
                    <td class="p-1.5">
                      <select v-model="row.installation_budget_line_id" :aria-label="t('installation.item')" class="input min-w-48 text-xs">
                        <option value="">{{ row.item_label ? `${t('installation.chooseItem')} (${row.item_label})` : t('installation.chooseItem') }}</option>
                        <option v-for="line in report.lines" :key="line.id" :value="line.id">{{ line.name }} ({{ line.unit }})</option>
                      </select>
                    </td>
                    <td class="p-1.5">
                      <select v-model="row.kind" @change="syncImportedEntryKind(row)" :aria-label="t('installation.activity')" class="input min-w-44 text-xs">
                        <option v-for="kind in visibleKinds" :key="kind" :value="kind" :disabled="report.project.status === 'pending' && kind !== 'request'">{{ t(`installation.kinds.${kind}`) }}</option>
                      </select>
                    </td>
                    <td class="p-1.5">
                      <input v-model="row.entry_date" type="date" :aria-label="t('sales.date')" class="input min-w-36 text-xs" />
                    </td>
                    <td class="p-1.5">
                      <select v-if="['request', 'expense'].includes(row.kind)" v-model="row.category" :aria-label="t('installation.category')" class="input min-w-28 text-xs">
                        <option value="material">{{ t('installation.material') }}</option>
                        <option value="service">{{ t('installation.service') }}</option>
                      </select>
                      <span v-else class="px-2 text-gray-500">{{ ['purchase', 'stock'].includes(row.kind) ? t('installation.material') : '-' }}</span>
                    </td>
                    <td class="p-1.5">
                      <input v-model.number="row.quantity" type="number" min="0.001" max="1000000" step="0.001" :aria-label="t('sales.quantity')" class="input min-w-24 text-xs" />
                    </td>
                    <td class="p-1.5">
                      <input v-if="financialKinds.includes(row.kind)" v-model.number="row.amount" type="number" :min="row.kind === 'stock' ? 0 : 0.01" max="9999999999999.99" step="0.01" :aria-label="t('ui.amount')" class="input min-w-32 text-xs" />
                      <span v-else class="px-2 text-gray-400">-</span>
                    </td>
                    <td class="p-1.5">
                      <input v-model="row.reference" maxlength="255" :placeholder="['purchase', 'stock'].includes(row.kind) ? t('installation.reference') + ' *' : ''" :aria-label="t('installation.reference')" class="input min-w-36 text-xs" />
                    </td>
                    <td class="p-1.5">
                      <input v-model="row.notes" maxlength="5000" :aria-label="t('projectInvestment.progress.notes')" class="input min-w-40 text-xs" />
                    </td>
                    <td class="p-1.5 whitespace-nowrap">
                      <button type="button" @click="importEntriesList.splice(importEntriesList.indexOf(row), 1)" class="text-red-600">{{ t('common.delete') }}</button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-if="!importEntriesValid" class="text-xs text-red-700">{{ t('installation.importEntriesInvalidHint') }}</p>
            <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
            <div class="flex flex-wrap gap-3">
              <button type="button" @click="saveImportedEntries" :disabled="saving || !importEntriesValid" class="btn-primary disabled:opacity-40">{{ t('installation.importEntriesSave') }}</button>
              <button type="button" @click="clearVisibleImports" :disabled="saving" class="btn-secondary">{{ t('common.cancel') }}</button>
            </div>
          </template>
        </div>
        <form v-if="canWrite && report.lines.length && (isRequestsTab || report.project.status !== 'pending')" @submit.prevent="saveEntry" class="card p-5 space-y-4" data-testid="entry-form">
          <h3 class="font-semibold">{{ t(isRequestsTab ? 'installation.addRequest' : 'installation.addEntry') }}</h3>
          <p v-if="entryForm.kind === 'purchase' || isRequestsTab" class="rounded-lg bg-blue-50 p-3 text-sm text-blue-800">{{ t('installation.purchaseShipmentHelp') }} <router-link to="/dashboard/deliveries" class="font-semibold underline">{{ t('nav.deliveries') }}</router-link></p>
          <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <label class="text-sm">{{ t('installation.item') }}<select v-model="entryForm.installation_budget_line_id" name="line_id" required class="input mt-1"><option value="">{{ t('installation.chooseItem') }}</option><option v-for="line in report.lines" :key="line.id" :value="line.id">{{ line.name }} ({{ line.unit }})</option></select></label>
            <label class="text-sm">{{ t('installation.activity') }}<select v-model="entryForm.kind" name="kind" @change="resetEntryValues" class="input mt-1"><option v-for="kind in visibleKinds" :key="kind" :value="kind" :disabled="report.project.status === 'pending' && kind !== 'request'">{{ t(`installation.kinds.${kind}`) }}</option></select></label>
            <label class="text-sm">{{ t('sales.date') }}<input v-model="entryForm.entry_date" name="entry_date" type="date" required class="input mt-1" /></label>
            <label v-if="['request', 'expense'].includes(entryForm.kind)" class="text-sm">{{ t('installation.category') }}<select v-model="entryForm.category" name="category" required class="input mt-1"><option value="material">{{ t('installation.material') }}</option><option value="service">{{ t('installation.service') }}</option></select></label>
            <label class="text-sm">{{ t('installation.quantityAdded') }}<input v-model.number="entryForm.quantity" name="quantity" type="number" min="0.001" max="1000000" step="0.001" :required="quantityKinds.includes(entryForm.kind) || (entryForm.kind === 'request' && requestRoute === 'purchase')" class="input mt-1" /></label>
            <label v-if="financialKinds.includes(entryForm.kind)" class="text-sm">{{ t(entryForm.kind === 'stock' ? 'installation.stockValue' : 'ui.amount') }}<input v-model.number="entryForm.amount" name="amount" :readonly="entryForm.kind === 'stock' && entryStockChoice?.source === 'rma'" type="number" :min="entryForm.kind === 'stock' ? 0 : 0.01" max="9999999999999.99" step="0.01" required class="input mt-1" /></label>
            <label class="text-sm">{{ t('installation.reference') }}<input v-model="entryForm.reference" name="reference" :required="['purchase', 'stock'].includes(entryForm.kind) && !entryFiles.length" :placeholder="t('installation.referencePlaceholder')" maxlength="255" class="input mt-1" /></label>
            <div class="text-sm sm:col-span-2">
              <label class="block font-medium text-gray-700">{{ t('installation.receiptUpload') }}
                <input ref="entryFileInput" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" @change="selectEntryFiles" :disabled="saving" class="block mt-1.5 text-xs text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100" />
              </label>
              <p class="mt-1 text-xs text-gray-500">{{ t('installation.receiptUploadHint') }}</p>
              <div v-if="entryFiles.length" class="mt-2 flex flex-wrap gap-2">
                <span v-for="(file, idx) in entryFiles" :key="idx" class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-1 text-xs text-indigo-800 border border-indigo-100">
                  <span class="truncate max-w-48">{{ file.name }}</span>
                  <button type="button" @click="removeEntryFile(idx)" class="font-bold text-indigo-500 hover:text-red-600" :aria-label="t('common.delete')">Ã—</button>
                </span>
              </div>
            </div>
          </div>
          <div v-if="entryForm.kind === 'stock'" class="rounded-lg border border-indigo-100 bg-indigo-50/40 p-3">
            <InstallationStockPicker :key="stockPickerKey" :base-url="base()" v-model="entryStockChoice" />
          </div>
          <label class="block text-sm">{{ t('projectInvestment.progress.notes') }}<textarea v-model="entryForm.notes" name="notes" maxlength="5000" class="input mt-1" rows="2"></textarea></label>
          <p class="text-xs text-gray-500">{{ t(isRequestsTab ? 'installation.requestsHelp' : 'installation.entryHelp') }}</p>
          <p v-if="report.project.status === 'pending'" class="text-sm text-amber-700">{{ t('installation.approvalHelp') }}</p>
          <button :disabled="saving" class="btn-primary disabled:opacity-40">{{ t('common.save') }}</button>
        </form>
        <p v-else-if="canWrite && report.project.status === 'pending' && !isRequestsTab" class="card p-6 text-amber-700">{{ t('installation.approvalHelp') }}</p>
        <p v-else-if="!report.lines.length" class="card p-6">{{ t('installation.empty') }}</p>
        <div class="table-wrapper"><div class="card-header font-semibold">{{ t(isRequestsTab ? 'installation.requestHistory' : 'installation.history') }}</div><div class="overflow-x-auto">
          <table class="min-w-full text-sm"><thead class="table-header"><tr><th class="p-3 text-left">{{ t('sales.date') }}</th><th class="p-3 text-left">{{ t('installation.item') }}</th><th class="p-3 text-left">{{ t('installation.activity') }}</th><th class="p-3 text-right">{{ t('sales.quantity') }}</th><th class="p-3 text-right">{{ t('ui.amount') }}</th><th class="p-3 text-left">{{ t('installation.reference') }}</th><th class="p-3 text-left">{{ t('ui.recordedBy') }}</th><th class="p-3 text-left">{{ t('sales.actions') }}</th></tr></thead>
            <tbody class="divide-y bg-white"><tr v-for="entry in visibleEntries" :key="entry.id" :class="entry.voided_at ? 'bg-gray-50 text-gray-400' : ''"><td class="p-3 whitespace-nowrap">{{ displayDate(entry.entry_date) }}</td><td class="p-3">{{ entry.line?.name }}</td><td class="p-3">{{ t(`installation.kinds.${entry.kind}`) }}<div v-if="entry.kind === 'stock'" class="mt-1 text-xs"><template v-if="entry.stock_issued_at"><p class="text-indigo-700">{{ entry.current_stock?.product?.title || entry.returned_item?.product?.title }}</p><p class="text-gray-500">{{ t(entry.returned_item_id ? 'installation.rmaStock' : 'installation.regularStock') }} · {{ entry.current_stock?.warehouse?.name || entry.returned_item?.serial_number || t('installation.stockIssued') }}</p></template><button v-else-if="canWrite && !entry.voided_at" type="button" @click="openStockPicker(entry)" class="font-medium text-indigo-600 hover:underline">{{ t('installation.chooseStock') }}</button></div><p v-if="entry.kind === 'request'" class="text-xs text-indigo-700">{{ t(entry.funding_route === 'purchase' ? 'projectFinance.viaPurchase' : 'projectFinance.viaExpense') }}</p><p v-if="entry.category" class="text-xs text-gray-500">{{ t(`installation.${entry.category}`) }}</p></td><td class="p-3 text-right">{{ number(entry.quantity) }}</td><td class="p-3 text-right whitespace-nowrap">{{ currency(entry.amount) }}</td><td class="p-3"><p>{{ entry.reference || '-' }}</p><div v-if="entry.files?.length" class="mt-1 flex flex-wrap gap-1.5"><button v-for="file in entry.files" :key="file.id" type="button" @click="openEntryAttachment(entry, file)" class="inline-flex items-center gap-1 rounded bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100 hover:underline">ðŸ“Ž {{ file.name }}</button></div><label v-if="canWrite && !entry.voided_at && (entry.files?.length || 0) < 5" class="mt-1.5 inline-block cursor-pointer text-xs font-medium text-indigo-600 hover:underline">+ {{ t('installation.attachReceipt') }}<input type="file" multiple accept=".jpg,.jpeg,.png,.pdf" @change="attachFilesToExistingEntry(entry, $event)" :disabled="saving" class="hidden" /></label><p class="mt-1 text-xs whitespace-pre-wrap">{{ entry.notes }}</p></td><td class="p-3">{{ entry.user?.name || '-' }}</td><td class="p-3 min-w-48"><template v-if="entry.voided_at"><p>{{ t('installation.voided') }} Â· {{ entry.voider?.name }}</p><p class="text-xs whitespace-pre-wrap">{{ entry.void_reason }}</p></template><form v-else-if="canWrite && !entry.adjustment_id && !report.entries.some(row => row.adjustment_source_id === entry.id)" @submit.prevent="voidEntry(entry)" class="flex gap-2"><input v-model="voidReasons[entry.id]" required maxlength="5000" :aria-label="t('installation.voidReason')" :placeholder="t('installation.voidReason')" class="input text-xs" /><button :disabled="saving" class="text-red-600 text-xs">{{ t('installation.void') }}</button></form></td></tr><tr v-if="!visibleEntries.length"><td colspan="8" class="p-8 text-center text-gray-500">{{ t('installation.noEntries') }}</td></tr></tbody>
          </table>
        </div></div>
      </div>
    </template>
    <div v-if="stockEntry" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/40 p-4" @click.self="stockEntry = null" @keydown.esc="stockEntry = null">
      <form @submit.prevent="assignEntryStock" role="dialog" aria-modal="true" aria-labelledby="stock-source-title" class="w-full max-w-xl rounded-xl bg-white p-6 space-y-4 shadow-xl">
        <h3 id="stock-source-title" class="font-semibold">{{ t('installation.chooseStock') }}</h3>
        <p class="text-sm text-slate-600">{{ stockEntry.line?.name }} · {{ number(stockEntry.quantity) }} {{ stockEntry.line?.unit }}</p>
        <InstallationStockPicker :base-url="base()" v-model="existingStockChoice" />
        <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
        <div class="flex justify-end gap-3">
          <button type="button" @click="stockEntry = null" :disabled="saving" class="btn-secondary">{{ t('common.cancel') }}</button>
          <button :disabled="saving || !existingStockChoice" class="btn-primary disabled:opacity-40">{{ t('common.save') }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import { useAuthStore } from '../../stores/auth';
import { displayDate, uiLocale } from '../../utils/uiText';
import InstallationStockPicker from '../../components/InstallationStockPicker.vue';
import InstallationAdjustments from '../../components/InstallationAdjustments.vue';

const route = useRoute(), { t } = useI18n(), auth = useAuthStore();
const report = ref(null), loading = ref(true), saving = ref(false), error = ref(''), success = ref('');
const entryStockChoice = ref(null), stockEntry = ref(null), existingStockChoice = ref(null);
const stockPickerKey = ref(0);
const openStockPicker = entry => { error.value = ''; existingStockChoice.value = null; stockEntry.value = entry; };
const assignEntryStock = () => mutate(async () => {
  if (!existingStockChoice.value) throw new Error(t('installation.chooseStock'));
  await api.post(`${base()}/entries/${stockEntry.value.id}/stock-source`, {
    current_stock_id: existingStockChoice.value.current_stock_id,
    returned_item_id: existingStockChoice.value.returned_item_id,
  });
  stockEntry.value = null;
});
watch(entryStockChoice, choice => { if (choice?.source === 'rma') entryForm.value.amount = 0; });
const activeTab = ref(route.query.tab === 'requests' ? 'requests' : 'report'), editingLine = ref(null), voidReasons = ref({});
const requestRoute = ref('expense');
const weights = ref({ delivery: 30, installation: 50, testing: 20 });
const weightTotal = computed(() => Object.values(weights.value).reduce((sum, value) => sum + Number(value), 0));
const weightsDirty = computed(() => report.value && ['delivery', 'installation', 'testing'].some(key => Number(weights.value[key]) !== Number(report.value.weights[key])));
const canWrite = computed(() => auth.user?.role !== 'viewer' && !['completed', 'cancelled'].includes(report.value?.project.status));
const priceFields = ['material_cost', 'service_cost', 'material_price', 'service_price'];
const moneyCards = ['budget', 'quotation', 'planned_profit', 'requested', 'cash_spent', 'stock_value', 'actual_cost', 'remaining_budget'];
const quantityColumns = ['quantity', 'purchased_quantity', 'stock_quantity', 'delivered_quantity', 'installed_quantity', 'tested_quantity'];
const isRequestsTab = computed(() => activeTab.value === 'requests');
const visibleEntries = computed(() => (report.value?.entries || []).filter(entry => (entry.kind === 'request') === isRequestsTab.value));
const kinds = ['request', 'purchase', 'stock', 'delivery', 'installation', 'testing', 'expense'];
const visibleKinds = computed(() => isRequestsTab.value ? ['request'] : kinds.filter(kind => kind !== 'request'));
const quantityKinds = ['purchase', 'stock', 'delivery', 'installation', 'testing'];
const financialKinds = ['request', 'purchase', 'stock', 'expense'];
const blankLine = () => ({ name: '', unit: '', quantity: 1, material_cost: 0, service_cost: 0, material_price: 0, service_price: 0, notes: '' });
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const blankEntry = () => ({ installation_budget_line_id: '', kind: 'request', category: 'material', entry_date: today(), quantity: 1, amount: 0, reference: '', notes: '' });
const entryDrafts = ref({ requests: blankEntry(), journal: { ...blankEntry(), kind: 'purchase' } });
const fileDrafts = ref({ requests: [], journal: [] });
const draftKey = computed(() => isRequestsTab.value ? 'requests' : 'journal');
const entryForm = computed({ get: () => entryDrafts.value[draftKey.value], set: value => { entryDrafts.value[draftKey.value] = value; } });
const entryFiles = computed({ get: () => fileDrafts.value[draftKey.value], set: value => { fileDrafts.value[draftKey.value] = value; } });
const lineForm = ref(blankLine()), entryFileInput = ref(null);
const importLines = ref([]), importSkippedCount = ref(0), importEntriesList = ref([]);
const visibleImportedEntries = computed(() => importEntriesList.value.filter(row => (row.kind === 'request') === isRequestsTab.value));
const otherImportedCount = computed(() => importEntriesList.value.length - visibleImportedEntries.value.length);
const clearVisibleImports = () => { importEntriesList.value = importEntriesList.value.filter(row => !visibleImportedEntries.value.includes(row)); };
const normalizeUnitKey = unit => {
  const u = String(unit || '').trim().toLowerCase();
  if (['pcs', 'pc', 'piece', 'pieces', 'unit', 'units', 'buah'].includes(u)) return 'pcs';
  if (['m', 'meter', 'metre'].includes(u)) return 'meter';
  return u;
};
const lineIdentityKey = (name, unit) => `${String(name || '').replace(/\s+/g, ' ').trim().toLowerCase()}|${normalizeUnitKey(unit)}`;
const missingProjectSources = computed(() => {
  const sources = report.value?.progress_sources || [];
  const lines = report.value?.lines || [];
  const linkedKeys = new Set(lines.map(l => l.resolved_source?.key || l.progress_source).filter(Boolean));
  const existingIdentities = new Set(lines.map(l => lineIdentityKey(l.name, l.unit)));
  return sources.filter(src => !linkedKeys.has(src.key) && !existingIdentities.has(lineIdentityKey(src.name, src.unit)));
});
const importValid = computed(() => importLines.value.length > 0 && importLines.value.every(line => line.name.trim() && line.unit.trim() && Number.isFinite(line.quantity) && line.quantity > 0 && line.quantity <= 1000000 && priceFields.every(field => Number.isFinite(line[field]) && line[field] >= 0)));
const isImportedEntryValid = row => {
  if (!row.installation_budget_line_id || !kinds.includes(row.kind) || row.kind_unrecognized) return false;
  if (report.value?.project.status === 'pending' && row.kind !== 'request') return false;
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(row.entry_date || ''))) return false;
  if (['request', 'expense'].includes(row.kind) && !['material', 'service'].includes(row.category)) return false;
  if (quantityKinds.includes(row.kind) || (row.quantity !== '' && row.quantity != null)) {
    const qty = Number(row.quantity);
    if (row.quantity === '' || !Number.isFinite(qty) || qty < 0.001 || qty > 1000000) return false;
  }
  if (financialKinds.includes(row.kind)) {
    const amt = Number(row.amount);
    const minAmt = row.kind === 'stock' ? 0 : 0.01;
    if (row.amount === '' || !Number.isFinite(amt) || amt < minAmt || amt > 9999999999999.99) return false;
  }
  if (['purchase', 'stock'].includes(row.kind) && !String(row.reference || '').trim()) return false;
  return true;
};
const importEntriesValid = computed(() => visibleImportedEntries.value.length > 0
  && visibleImportedEntries.value.every(row => isImportedEntryValid(row)
    && (row.kind !== 'request' || requestRoute.value !== 'purchase' || Number(row.quantity) > 0)));
const currency = value => new Intl.NumberFormat(uiLocale(), { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
const number = value => new Intl.NumberFormat(uiLocale(), { maximumFractionDigits: 3 }).format(Number(value || 0));
const base = () => `/project-investments/${route.params.id}/installation`;
let latestRequest = 0;
const load = async (preserveWeights = false) => {
  const request = ++latestRequest;
  const keepWeights = preserveWeights && weightsDirty.value;
  loading.value = true;
  try {
    const response = await api.get(base());
    if (request === latestRequest) { report.value = response.data; if (!keepWeights) weights.value = { ...response.data.weights }; }
  } catch (err) {
    if (request === latestRequest) error.value = err.response?.status === 404 ? t('installation.notFound') : t('installation.loadError');
    throw err;
  } finally { if (request === latestRequest) loading.value = false; }
};
const mutate = async operation => {
  if (saving.value) return;
  saving.value = true; error.value = ''; success.value = '';
  try { await operation(); success.value = t('installation.saved'); await load(); }
  catch (err) { error.value = Object.values(err.response?.data?.errors || {}).flat()[0] || err.response?.data?.message || t('installation.saveError'); }
  finally { saving.value = false; }
};
const retry = () => { error.value = ''; load().catch(() => {}); };
const resetLine = () => { editingLine.value = null; lineForm.value = blankLine(); };
const editLine = line => { editingLine.value = line.id; lineForm.value = Object.fromEntries(Object.keys(blankLine()).map(key => [key, line[key] ?? ''])); window.scrollTo({ top: 0, behavior: 'smooth' }); };
const saveLine = () => mutate(async () => { if (editingLine.value) await api.put(`${base()}/lines/${editingLine.value}`, lineForm.value); else await api.post(`${base()}/lines`, lineForm.value); resetLine(); });
const deleteLine = line => { if (confirm(t('installation.confirmDelete', { name: line.name }))) mutate(async () => { await api.delete(`${base()}/lines/${line.id}`); if (editingLine.value === line.id) resetLine(); }); };
const saveWeights = () => mutate(() => api.put(`${base()}/weights`, weights.value));
const setProgressSource = (line, source) => mutate(() => api.put(`${base()}/lines/${line.id}/progress-source`, {progress_source: source}));
const refreshReport = () => { if (!loading.value && !saving.value) load(true).catch(() => {}); };
const downloadBudgetTemplate = async () => {
  const { downloadInstallationBudgetTemplate } = await import('../../utils/installationWorkbook');
  downloadInstallationBudgetTemplate(report.value?.project.project_code || 'PROJECT');
};
const loadMissingSourcesIntoPreview = () => {
  error.value = '';
  importSkippedCount.value = 0;
  importLines.value = missingProjectSources.value.map(src => ({
    name: src.name,
    unit: src.unit || 'pcs',
    quantity: Number(src.quantity) || 1,
    material_cost: 0,
    service_cost: 0,
    material_price: src.is_service ? 0 : Number(src.unit_price || 0),
    service_price: src.is_service ? Number(src.unit_price || 0) : 0,
    notes: '',
    progress_source: src.key,
  }));
  activeTab.value = 'budget';
};
const readBudgetFile = async event => {
  const file = event.target.files[0];
  if (!file) return;
  error.value = ''; importLines.value = []; importSkippedCount.value = 0;
  try {
    if (file.size > 60 * 1024 * 1024) throw new Error('size');
    const { readInstallationBudget } = await import('../../utils/installationWorkbook');
    const parsed = readInstallationBudget(await file.arrayBuffer());
    const existing = new Set((report.value?.lines || []).map(l => lineIdentityKey(l.name, l.unit)));
    if (existing.size > 0) {
      const filtered = parsed.filter(line => !existing.has(lineIdentityKey(line.name, line.unit)));
      importSkippedCount.value = parsed.length - filtered.length;
      if (!filtered.length) {
        error.value = t('installation.importAllExistingError');
        return;
      }
      importLines.value = filtered;
    } else {
      importLines.value = parsed;
    }
  } catch { error.value = t('installation.importError'); }
  finally { event.target.value = ''; }
};
const importBudget = () => mutate(async () => {
  const mode = report.value?.lines?.length ? 'append' : 'initial';
  await api.post(`${base()}/import-budget`, { mode, lines: importLines.value });
  importLines.value = [];
  importSkippedCount.value = 0;
});
const downloadEntriesTemplate = async () => {
  const { downloadInstallationEntriesTemplate } = await import('../../utils/installationWorkbook');
  downloadInstallationEntriesTemplate({
    lines: report.value?.lines || [],
    projectCode: report.value?.project.project_code || 'PROJECT',
    projectStatus: report.value?.project.status || 'active',
    defaultDate: today(),
    entryScope: isRequestsTab.value ? 'requests' : 'realization',
  });
};
const syncImportedEntryKind = row => {
  row.kind_unrecognized = false;
  if (['purchase', 'stock'].includes(row.kind)) row.category = 'material';
  else if (['request', 'expense'].includes(row.kind) && !['material', 'service'].includes(row.category)) row.category = 'material';
};
const readEntriesFile = async event => {
  const file = event.target.files[0];
  if (!file) return;
  error.value = ''; importEntriesList.value = [];
  try {
    if (file.size > 60 * 1024 * 1024) throw new Error('size');
    const { readInstallationEntries } = await import('../../utils/installationWorkbook');
    importEntriesList.value = readInstallationEntries(await file.arrayBuffer(), report.value?.lines || [], today());
  } catch (err) {
    error.value = err?.message === 'empty'
      ? t('installation.importEntriesEmptyError')
      : err?.message === 'rab_file'
        ? t('installation.importEntriesRabFileError')
        : t('installation.importEntriesError');
  } finally { event.target.value = ''; }
};
const saveImportedEntries = () => mutate(async () => {
  const entries = visibleImportedEntries.value.map(row => ({
    installation_budget_line_id: Number(row.installation_budget_line_id),
    kind: row.kind,
    funding_route: row.kind === 'request' ? requestRoute.value : null,
    category: ['request', 'expense'].includes(row.kind) ? row.category : (['purchase', 'stock'].includes(row.kind) ? 'material' : null),
    entry_date: row.entry_date,
    quantity: row.quantity !== '' && row.quantity != null ? Math.round(Number(row.quantity) * 1000) / 1000 : null,
    amount: financialKinds.includes(row.kind) ? Math.round(Number(row.amount) * 100) / 100 : null,
    reference: String(row.reference || '').trim() || null,
    notes: String(row.notes || '').trim() || null,
  }));
  await api.post(`${base()}/import-entries`, { entries });
  clearVisibleImports();
});
const resetEntryValues = () => { entryForm.value.quantity = 1; entryForm.value.amount = 0; };
const validateReceiptFiles = fileList => {
  const allowedExt = /\.(jpe?g|png|pdf)$/i;
  const selected = Array.from(fileList || []);
  if (selected.length > 5 || selected.some(f => !allowedExt.test(f.name) || f.size > 20 * 1024 * 1024)) {
    error.value = t('installation.receiptFileError');
    return null;
  }
  return selected;
};
const selectEntryFiles = event => {
  const valid = validateReceiptFiles(event.target.files);
  if (!valid) { event.target.value = ''; return; }
  error.value = '';
  entryFiles.value = valid;
  if (!entryForm.value.reference.trim() && valid[0]) {
    entryForm.value.reference = valid[0].name.slice(0, 255);
  }
};
const removeEntryFile = idx => {
  entryFiles.value.splice(idx, 1);
  if (!entryFiles.value.length && entryFileInput.value) entryFileInput.value.value = '';
};
const saveEntry = () => mutate(async () => {
  const data = { ...entryForm.value };
  if (data.kind === 'stock') {
    if (!entryStockChoice.value) throw new Error(t('installation.chooseStock'));
    data.current_stock_id = entryStockChoice.value.current_stock_id;
    data.returned_item_id = entryStockChoice.value.returned_item_id;
  }
  if (data.kind === 'request') data.funding_route = requestRoute.value;
  if (!quantityKinds.includes(data.kind) && (data.quantity === '' || data.quantity == null)) delete data.quantity;
  if (!financialKinds.includes(data.kind)) delete data.amount;
  if (entryFiles.value.length) {
    const formData = new FormData();
    Object.entries(data).forEach(([k, v]) => {
      if (v !== null && v !== undefined && v !== '') formData.append(k, v);
    });
    entryFiles.value.forEach(file => formData.append('attachments[]', file));
    await api.post(`${base()}/entries`, formData, { headers: { 'Content-Type': 'multipart/form-data' } });
  } else {
    await api.post(`${base()}/entries`, data);
  }
  entryFiles.value = [];
  if (entryFileInput.value) entryFileInput.value.value = '';
  entryForm.value = { ...blankEntry(), installation_budget_line_id: data.installation_budget_line_id, kind: data.kind };
  entryStockChoice.value = null;
  ++stockPickerKey.value;
});
const attachFilesToExistingEntry = async (entry, event) => {
  const valid = validateReceiptFiles(event.target.files);
  event.target.value = '';
  if (!valid || !valid.length) return;
  await mutate(async () => {
    const formData = new FormData();
    valid.forEach(file => formData.append('attachments[]', file));
    await api.post(`${base()}/entries/${entry.id}/attachments`, formData, { headers: { 'Content-Type': 'multipart/form-data' } });
  });
};
const openEntryAttachment = async (entry, file) => {
  error.value = '';
  try {
    const response = await api.get(`${base()}/entries/${entry.id}/attachments/${file.id}`, { responseType: 'blob' });
    const mime = file.mime || response.headers['content-type'] || 'application/octet-stream';
    const url = window.URL.createObjectURL(new Blob([response.data], { type: mime }));
    const win = window.open(url, '_blank', 'noopener');
    if (!win) {
      const link = document.createElement('a');
      link.href = url;
      link.download = file.name || 'bukti';
      document.body.appendChild(link);
      link.click();
      link.remove();
    }
    setTimeout(() => window.URL.revokeObjectURL(url), 60000);
  } catch {
    error.value = t('installation.receiptDownloadError');
  }
};
const voidEntry = entry => mutate(async () => { await api.post(`${base()}/entries/${entry.id}/void`, { reason: voidReasons.value[entry.id] }); delete voidReasons.value[entry.id]; });
watch(() => route.params.id, () => { report.value = null; error.value = ''; success.value = ''; importLines.value = []; importEntriesList.value = []; resetLine(); entryForm.value = blankEntry(); load().catch(() => {}); }, { immediate: true });
const refreshTimer = setInterval(() => { if (!document.hidden && !document.activeElement?.matches('input,select,textarea')) refreshReport(); }, 30000);
window.addEventListener('focus', refreshReport);
onBeforeUnmount(() => { latestRequest++; clearInterval(refreshTimer); window.removeEventListener('focus', refreshReport); });
</script>
