<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap justify-between items-center gap-4">
      <div>
        <h2 class="text-2xl font-bold bg-gradient-to-r from-purple-600 to-indigo-600 bg-clip-text text-transparent">{{ t('projectsPage.title') }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ t('projectsPage.subtitle') }}</p>
      </div>
      <router-link
        v-if="canManage"
        :to="{ name: 'ProjectCreate' }"
        class="px-6 py-3 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-lg hover:from-purple-700 hover:to-purple-800 transition-all duration-200 shadow-md hover:shadow-lg font-medium">
        {{ t('projectsPage.newProject') }}
      </router-link>
    </div>

    <!-- Filters -->
    <div class="card p-4">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <input v-model="filters.search" @input="loadProjects(1)" type="search" :aria-label="t('projectsPage.search')" :placeholder="$t('ui.searchByProjectNameCodeOrClient')" class="input" />
        <select v-model="filters.type" @change="loadProjects(1)" :aria-label="t('projectsPage.type')" class="input">
          <option value="">{{ t('projectsPage.allTypes') }}</option>
          <option v-for="type in projectTypes" :key="type" :value="type">{{ t(projectTypeKey(type)) }}</option>
        </select>
        <select v-model="filters.status" @change="loadProjects(1)" :aria-label="$t('projectInvestment.materials.status')" class="input">
          <option value="">{{ $t('sales.allStatus') }}</option>
          <option value="pending">{{ $t('labels.pending_approval') }}</option>
          <option value="approved">{{ $t('labels.approved') }}</option>
          <option value="active">{{ $t('labels.active') }}</option>
          <option value="completed">{{ $t('labels.completed') }}</option>
          <option value="cancelled">{{ $t('labels.cancelled') }}</option>
        </select>
      </div>
    </div>

    <!-- Projects Table -->
    <div class="table-wrapper">
      <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">{{ t('projectsPage.list') }}</h3>
      </div>

      <div v-if="loading" class="p-8 text-center">
        <p class="text-gray-600">{{ $t('common.loading') }}</p>
      </div>

      <div v-else-if="listError" role="alert" class="p-6 text-red-700">
        <p>{{ listError }}</p><button @click="loadProjects(1)" class="btn-secondary mt-3">{{ t('projectsPage.retry') }}</button>
      </div>
      <div v-else class="overflow-x-auto">
      <table class="min-w-full">
        <thead class="table-header">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.projectCode') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.type') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.projectName') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('ui.client') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.totalValue') }}</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ $t('projectInvestment.materials.status') }}</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ $t('sales.actions') }}</th>
          </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200">
          <tr v-for="project in projects.data" :key="project.id" class="hover:bg-gray-50">
            <td class="px-6 py-4 text-sm font-medium text-gray-900">{{ project.project_code }}</td>
            <td class="px-6 py-4">
              <span :class="projectTypeBadge(project.type)" class="px-2 py-1 text-xs rounded-full whitespace-nowrap">
                {{ t(projectTypeKey(project.type)) }}
              </span>
            </td>
            <td class="px-6 py-4 text-sm text-gray-900">{{ project.project_name }}</td>
            <td class="px-6 py-4">
              <div class="text-sm font-medium text-gray-900">{{ project.client_name }}</div>
              <div class="text-xs text-gray-500">{{ project.client_contact }}</div>
            </td>
            <td class="px-6 py-4 text-sm font-bold text-gray-900">{{ formatCurrency(project.total_value) }}</td>
            <td class="px-6 py-4">
              <span :class="getStatusBadge(project.status)">{{ $label(project.status) }}</span>
            </td>
            <td class="px-6 py-4 text-right text-sm space-x-2">
              <router-link :to="{ name: 'ProjectInvestmentDetail', params: { id: project.id } }" :aria-label="`${t('projectsPage.manage')} — ${project.project_name}`" class="inline-flex rounded-lg bg-cyan-600 px-4 py-2 text-white hover:bg-cyan-700 whitespace-nowrap">{{ t('projectsPage.manage') }}</router-link>
            </td>
          </tr>
          <tr v-if="!projects.data?.length"><td colspan="7" class="px-6 py-12 text-center text-gray-500">{{ t('projectsPage.empty') }}</td></tr>
        </tbody>
      </table>
      </div>

      <!-- Pagination -->
      <div v-if="!loading && !listError && projects.data?.length" class="px-6 py-4 bg-gray-50 flex flex-wrap gap-3 justify-between">
        <p class="text-sm text-gray-700">{{ $t('sales.showing') }} {{ projects.from }} {{ $t('ui.to') }} {{ projects.to }} {{ $t('sales.of') }} {{ projects.total }}</p>
        <div class="flex space-x-2">
          <button @click="loadProjects(projects.current_page - 1)" :disabled="!projects.prev_page_url" class="btn-secondary disabled:opacity-50">{{ $t('sales.previous') }}</button>
          <button @click="loadProjects(projects.current_page + 1)" :disabled="!projects.next_page_url" class="btn-secondary disabled:opacity-50">{{ $t('sales.next') }}</button>
        </div>
      </div>
    </div>

  </div>
</template>

<script setup>
import { uiLocale } from '../../utils/uiText';

import { ref, computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import { useAuthStore } from '../../stores/auth';
import { projectTypes, projectTypeKey, projectTypeBadge } from '../../utils/projectTypes';

const { t } = useI18n();

const projects = ref({ data: [] });

const loading = ref(true);



const listError = ref('');
const auth = useAuthStore();
const canManage = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
let latestRequest = 0;

const filters = ref({ search: '', status: '', type: '' });



const formatCurrency = (value) => {
  return 'Rp ' + Number(value || 0).toLocaleString(uiLocale());
};

const formatDate = (date) => {
  if (!date) return '-';
  return new Date(date).toLocaleDateString(uiLocale());
};

const getStatusBadge = (status) => {
  const badges = {
    pending: 'badge-warning',
    approved: 'badge-info',
    active: 'badge-primary',
    completed: 'badge-success',
    cancelled: 'badge-danger',
  };
  return badges[status] || 'badge';
};

const loadProjects = async (page = 1) => {
  const requestId = ++latestRequest;
  loading.value = true;
  listError.value = '';
  try {
    const response = await api.get('/project-investments', { params: { page, ...filters.value } });
    if (requestId === latestRequest) projects.value = response.data;
  } catch (err) {
    if (requestId === latestRequest) listError.value = t('projectsPage.loadError');
  } finally {
    if (requestId === latestRequest) loading.value = false;
  }
};

onMounted(() => {
  loadProjects();
});
</script>


