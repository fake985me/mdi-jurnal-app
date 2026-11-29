<template>
  <div class="space-y-6" :class="{ 'form-page': formPage }">
    <!-- Header -->
    <div class="flex flex-wrap justify-between items-center gap-3">
      <div>
        <h2 class="text-2xl font-bold bg-linear-to-r from-indigo-600 to-blue-600 bg-clip-text text-transparent">{{ $t('ui.salesTeamManagement') }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ $t('ui.manageSalesPeopleAndCommissionRates') }}</p>
      </div>
      <button
        @click="openFormPage()"
        class="px-6 py-3 bg-linear-to-r from-indigo-600 to-indigo-700 text-white rounded-lg hover:from-indigo-700 hover:to-indigo-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium"
      >
        {{ $t('ui.addSalesPerson') }}
      </button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
      <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-indigo-500">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm text-gray-600 mb-1">{{ $t('ui.totalTeam') }}</p>
            <p class="text-3xl font-bold text-gray-900">{{ salesPeople.length }}</p>
          </div>
          <div class="w-12 h-12 bg-indigo-100 rounded-full flex items-center justify-center">
            <span class="text-2xl">👥</span>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-green-500">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm text-gray-600 mb-1">{{ $t('labels.active') }}</p>
            <p class="text-3xl font-bold text-green-600">{{ activeCount }}</p>
          </div>
          <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
            <span class="text-2xl">✅</span>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-gray-500">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm text-gray-600 mb-1">{{ $t('labels.inactive') }}</p>
            <p class="text-3xl font-bold text-gray-600">{{ inactiveCount }}</p>
          </div>
          <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center">
            <span class="text-2xl">⏸️</span>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-purple-500">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm text-gray-600 mb-1">{{ $t('ui.avgCommission') }}</p>
            <p class="text-3xl font-bold text-purple-600">{{ avgCommission }}%</p>
          </div>
          <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
            <span class="text-2xl">💰</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Sales People Table -->
    <div class="table-wrapper">
      <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">{{ $t('ui.salesTeamMembers') }}</h3>
      </div>

      <div v-if="loading" class="p-8 text-center">
        <p class="text-gray-600">{{ $t('ui.loadingSalesPeople') }}</p>
      </div>

      <table v-else class="min-w-full">
        <thead class="table-header">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.name') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('labels.contact') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('labels.email') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.commission') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.materials.status') }}</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ $t('sales.actions') }}</th>
          </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
          <tr v-for="person in salesPeople" :key="person.id" class="hover:bg-gray-50">
            <td class="px-6 py-4">
              <div class="flex items-center">
                <div class="w-10 h-10 bg-linear-to-r from-indigo-500 to-blue-500 rounded-full flex items-center justify-center text-white font-bold">
                  {{ person.name.charAt(0).toUpperCase() }}
                </div>
                <span class="ml-3 text-sm font-medium text-gray-900">{{ person.name }}</span>
              </div>
            </td>
            <td class="px-6 py-4 text-sm text-gray-600">{{ person.phone || '-' }}</td>
            <td class="px-6 py-4 text-sm text-gray-600">{{ person.email || '-' }}</td>
            <td class="px-6 py-4">
              <span class="text-sm font-bold text-indigo-600">{{ person.commission_rate }}%</span>
            </td>
            <td class="px-6 py-4">
              <span :class="person.active ? 'badge-success' : 'badge-danger'">
                {{ person.active ? $t('labels.active') : $t('labels.inactive') }}
              </span>
            </td>
            <td class="px-6 py-4 text-right text-sm space-x-2">
              <button @click="editPerson(person)" class="text-indigo-600 hover:text-indigo-900">{{ $t('common.edit') }}</button>
              <button @click="deletePerson(person.id)" class="text-red-600 hover:text-red-900">{{ $t('common.delete') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Modal -->
    <div v-if="showModal" class="tab-form" :class="formPage ? 'mx-auto py-4 sm:py-8' : 'fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4'" @click.self="closeFormPage">
      <div class="bg-white rounded-xl p-5 sm:p-6 w-full overflow-y-auto shadow-md" :class="formPage ? '' : 'max-w-2xl max-h-[90dvh]'">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-xl font-bold text-gray-900">{{ editingPerson ? $t('ui.editSalesStaff') : $t('ui.addNewSalesStaff') }}</h3>
          <button type="button" @click="closeFormPage" class="text-gray-400 hover:text-gray-600 text-3xl leading-none">&times;</button>
        </div>
        
        <form @submit.prevent="savePerson" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.fullName') }}</label>
              <input v-model="form.name" required class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.phone') }}</label>
              <input v-model="form.phone" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('labels.email') }}</label>
              <input v-model="form.email" type="email" class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.commissionRate') }}</label>
              <input v-model.number="form.commission_rate" type="number" step="0.01" min="0" max="100" required class="input" />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.status') }}</label>
              <select v-model="form.active" required class="input">
                <option :value="true">{{ $t('labels.active') }}</option>
                <option :value="false">{{ $t('labels.inactive') }}</option>
              </select>
            </div>
          </div>

          <div v-if="error" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm">{{ $ui(error) }}</div>

          <div class="flex justify-end space-x-3 pt-4 border-t">
            <button type="button" @click="closeFormPage" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="saving" class="btn-primary">{{ saving ? $t('sales.saving') : $t('common.save') }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText } from '../../utils/uiText';

import { ref, onMounted, onBeforeUnmount, computed } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../services/api';

const route = useRoute();
const formPage = computed(() => route.query.create === '1' || Boolean(route.query.edit));

const salesPeople = ref([]);
const loading = ref(true);
const showModal = ref(false);
const editingPerson = ref(null);
const saving = ref(false);
const error = ref('');

const form = ref({
  name: '',
  phone: '',
  email: '',
  commission_rate: 0,
  active: true,
});

const activeCount = computed(() => salesPeople.value.filter(p => p.active).length);
const inactiveCount = computed(() => salesPeople.value.filter(p => !p.active).length);
const avgCommission = computed(() => {
  if (salesPeople.value.length === 0) return 0;
  const total = salesPeople.value.reduce((sum, p) => sum + parseFloat(p.commission_rate || 0), 0);
  return (total / salesPeople.value.length).toFixed(2);
});

const loadSalesPeople = async () => {
  loading.value = true;
  try {
    const response = await api.get('/sales-people');
    salesPeople.value = Array.isArray(response.data) ? response.data : (response.data?.data || []);
  } catch (err) {
    console.error(err);
  } finally {
    loading.value = false;
  }
};

const openFormPage = (personId = null) => {
  const target = personId
    ? `/dashboard/sales-people?edit=${encodeURIComponent(personId)}`
    : '/dashboard/sales-people?create=1';
  window.open(target, '_blank');
};

const closeFormPage = () => {
  if (window.opener) {
    window.close();
    window.setTimeout(() => {
      if (!window.closed) window.location.replace('/dashboard/sales-people');
    }, 150);
    return;
  }
  window.location.replace('/dashboard/sales-people');
};

const notifyListUpdated = () => {
  if (window.opener) {
    window.opener.postMessage({ type: 'admin-data-saved', resource: 'sales-people' }, window.location.origin);
  }
};

const onListUpdated = (event) => {
  if (event.origin === window.location.origin && event.data?.type === 'admin-data-saved' && event.data.resource === 'sales-people') {
    loadSalesPeople();
  }
};

const resetForm = () => {
  form.value = {
    name: '',
    phone: '',
    email: '',
    commission_rate: 5,
    active: true,
  };
  editingPerson.value = null;
  error.value = '';
};

const editPerson = (person) => {
  if (!formPage.value) {
    openFormPage(person.id);
    return;
  }
  editingPerson.value = person;
  form.value = {
    name: person.name,
    phone: person.phone,
    email: person.email,
    commission_rate: person.commission_rate,
    active: person.active,
  };
  showModal.value = true;
};

const savePerson = async () => {
  saving.value = true;
  error.value = '';
  
  try {
    if (editingPerson.value) {
      await api.put(`/sales-people/${editingPerson.value.id}`, form.value);
    } else {
      await api.post('/sales-people', form.value);
    }
    if (formPage.value) {
      notifyListUpdated();
      closeFormPage();
      return;
    }
    showModal.value = false;
    loadSalesPeople();
  } catch (err) {
    error.value = err.response?.data?.message || uiText("Gagal menyimpan");
  } finally {
    saving.value = false;
  }
};

const deletePerson = async (id) => {
  if (!confirm(uiText("Hapus staf penjualan ini?"))) return;
  try {
    await api.delete(`/sales-people/${id}`);
    loadSalesPeople();
  } catch (err) {
    alert(uiText("Gagal menghapus"));
  }
};

onMounted(() => {
  window.addEventListener('message', onListUpdated);
  if (!formPage.value) {
    loadSalesPeople();
    return;
  }

  const editId = Array.isArray(route.query.edit) ? route.query.edit[0] : route.query.edit;
  if (!editId) {
    resetForm();
    showModal.value = true;
    return;
  }

  api.get(`/sales-people/${encodeURIComponent(editId)}`).then(({ data }) => {
    editPerson(data);
  }).catch((err) => {
    console.error('Gagal memuat staf penjualan:', err);
    error.value = err.response?.data?.message || uiText('Gagal memuat staf penjualan');
    showModal.value = true;
  });
});

onBeforeUnmount(() => window.removeEventListener('message', onListUpdated));
</script>

<style scoped>
.form-page > :not(.tab-form) {
  display: none !important;
}
</style>

