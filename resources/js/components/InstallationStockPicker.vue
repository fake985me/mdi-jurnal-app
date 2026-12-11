<template>
  <div class="space-y-3">
    <div class="grid gap-3 sm:grid-cols-2">
      <label class="text-sm">{{ $t('installation.stockSource') }}
        <select v-model="source" class="input mt-1">
          <option value="regular">{{ $t('installation.regularStock') }}</option>
          <option value="rma">{{ $t('installation.rmaStock') }}</option>
        </select>
      </label>
      <label class="text-sm">{{ $t('projectCreate.searchProduct') }}
        <input v-model="search" type="search" class="input mt-1" />
      </label>
    </div>
    <label class="block text-sm">{{ $t('sales.product') }}
      <select v-model="selectedId" @change="select" required :disabled="loading" class="input mt-1">
        <option value="">{{ $t(loading ? 'ui.loading' : 'projectCreate.selectProduct') }}</option>
        <option v-for="option in options" :key="option.id" :value="option.id">{{ option.name }}{{ option.sku ? ` — ${option.sku}` : '' }} · {{ option.warehouse || option.condition }}{{ option.serial_number ? ` · SN: ${option.serial_number}` : '' }} · {{ $t('projectCreate.stock') }}: {{ option.quantity }}</option>
      </select>
    </label>
    <p v-if="error" role="alert" class="text-xs text-red-700">{{ error }}</p>
    <p v-else-if="!loading && !options.length" class="text-xs text-slate-500">{{ $t('installation.noStockOptions') }}</p>
    <p class="text-xs text-slate-500">{{ $t('installation.stockIssueHelp') }}</p>
    <p v-if="source === 'rma'" class="text-xs text-indigo-700">{{ $t('installation.rmaValueHelp') }}</p>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../services/api';

const props = defineProps({ baseUrl: { type: String, required: true }, modelValue: { type: Object, default: null } });
const emit = defineEmits(['update:modelValue']);
const { t } = useI18n();
const source = ref('regular'), search = ref(''), selectedId = ref(''), options = ref([]), loading = ref(false), error = ref('');
let timer, requestId = 0;
watch([source, search, () => props.baseUrl], () => {
  clearTimeout(timer);
  const id = ++requestId;
  selectedId.value = ''; options.value = []; emit('update:modelValue', null);
  loading.value = true; error.value = '';
  timer = setTimeout(async () => {
    try {
      const response = await api.get(`${props.baseUrl}/stock-options`, { params: { source: source.value, search: search.value } });
      if (id === requestId) options.value = response.data;
    } catch (failure) { if (id === requestId) error.value = failure.response?.data?.message || t('projectCreate.loadError'); }
    finally { if (id === requestId) loading.value = false; }
  }, 250);
}, { immediate: true });
const select = () => {
  const option = options.value.find(option => option.id === Number(selectedId.value));
  emit('update:modelValue', option ? { ...option, source: source.value,
    current_stock_id: source.value === 'regular' ? option.id : null,
    returned_item_id: source.value === 'rma' ? option.id : null,
  } : null);
};
onBeforeUnmount(() => { clearTimeout(timer); ++requestId; });
</script>
