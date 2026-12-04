<template>
  <div class="card p-4 sm:p-6">
    <p v-if="operationError" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ operationError }}</p>
        <!-- Tabs -->
        <div class="border-b border-gray-200 mb-4">
          <nav class="flex -mb-px overflow-x-auto">
            <router-link v-if="['installation', 'design_build'].includes(selectedProject?.type)" :to="{ name: 'ProjectInstallation', params: { id: selectedProject.id } }" class="px-4 py-2 text-sm font-medium whitespace-nowrap text-indigo-600">{{ t('installation.title') }}</router-link>
            <button @click="activeTab = 'overview'" :class="['px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap', activeTab === 'overview' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700']">
              {{ t('projectInvestment.tabs.overview') }}
            </button>
            <button @click="activeTab = 'items'" :class="['px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap', activeTab === 'items' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700']">
              {{ t('projectInvestment.tabs.items') }} ({{ selectedProject?.item_register?.length ?? ((selectedProject?.items?.length || 0) + (selectedProject?.materials?.length || 0)) }})
            </button>
            <button @click="openMaterials" :class="['px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap', activeTab === 'materials' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700']">
              {{ t('projectWorkspace.tab') }} ({{ groupProjectMaterials(selectedProject?.materials || []).length }})
            </button>
            <button @click="activeTab = 'progress'" :class="['px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap', activeTab === 'progress' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700']">
              {{ t('projectInvestment.tabs.progress') }}
            </button>
            <button @click="activeTab = 'history'" :class="['px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap', activeTab === 'history' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700']">{{ $t('ui.itemHistory') }}</button>
          </nav>
        </div>

        <!-- Overview Tab -->
        <div v-show="activeTab === 'overview'" class="space-y-4">
          <!-- PO Info -->
          <div v-if="selectedProject?.po_number" class="p-4 bg-blue-50 rounded-lg">
            <h4 class="font-semibold text-blue-800 mb-2">📋 {{ t('projectInvestment.po.title') }}</h4>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 text-sm">
              <div><span class="text-gray-500">{{ t('projectInvestment.po.number') }}:</span> <strong>{{ selectedProject?.po_number }}</strong></div>
              <div><span class="text-gray-500">{{ t('projectInvestment.po.value') }}:</span> <strong class="text-blue-600">{{ formatCurrency(selectedProject?.po_value) }}</strong></div>
              <div><span class="text-gray-500">{{ t('projectInvestment.po.date') }}:</span> {{ formatDate(selectedProject?.po_date) }}</div>
            </div>
          </div>

          <!-- Progress Bars -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="p-4 bg-green-50 rounded-lg">
              <div class="flex justify-between mb-2">
                <span class="text-sm font-medium text-gray-600">{{ t('projectInvestment.progress.delivery') }}</span>
                <span class="text-lg font-bold text-green-600">{{ selectedProject?.delivery_progress || 0 }}%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-full h-3">
                <div class="bg-green-500 h-3 rounded-full transition-all" :style="{width: (selectedProject?.delivery_progress || 0) + '%'}"></div>
              </div>
            </div>
            <div class="p-4 bg-purple-50 rounded-lg">
              <div class="flex justify-between mb-2">
                <span class="text-sm font-medium text-gray-600">{{ t('projectInvestment.progress.installation') }}</span>
                <span class="text-lg font-bold text-purple-600">{{ selectedProject?.installation_progress || 0 }}%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-full h-3">
                <div class="bg-purple-500 h-3 rounded-full transition-all" :style="{width: (selectedProject?.installation_progress || 0) + '%'}"></div>
              </div>
            </div>
          </div>

          <!-- Project Details -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-lg text-sm">
            <div><span class="text-gray-500">{{ t('projectInvestment.clientName') }}:</span> {{ selectedProject?.client_name }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.clientContact') }}:</span> {{ selectedProject?.client_contact || '-' }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.projectLocation') }}:</span> {{ selectedProject?.project_location || '-' }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.picName') }}:</span> {{ selectedProject?.pic_name || '-' }} {{ selectedProject?.pic_phone ? `(${selectedProject.pic_phone})` : '' }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.timeline.startDate') }}:</span> {{ formatDate(selectedProject?.start_date) }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.timeline.expectedEnd') }}:</span> {{ formatDate(selectedProject?.expected_end_date) || '-' }}</div>
            <div><span class="text-gray-500">{{ t('projectInvestment.timeline.duration') }}:</span> {{ selectedProject?.duration_days ? selectedProject.duration_days + ' ' + t('projectInvestment.timeline.days') : '-' }}</div>
            <div>
              <span class="text-gray-500">{{ t('projectInvestment.timeline.daysRemaining') }}:</span> 
              <span :class="selectedProject?.days_remaining < 0 ? 'text-red-600 font-bold' : 'text-green-600'">
                {{ selectedProject?.days_remaining ?? '-' }}
              </span>
            </div>
            <div><span class="text-gray-500">{{ t('projectInvestment.totalValue') }}:</span> <strong class="text-lg text-green-600">{{ formatCurrency(selectedProject?.total_value) }}</strong></div>
            <div v-if="selectedProject?.approved_at"><span class="text-gray-500">{{ t('projectInvestment.approvedAt') }}:</span> {{ formatDate(selectedProject?.approved_at) }}</div>
            <div class="sm:col-span-2" v-if="selectedProject?.scope_of_work">
              <span class="text-gray-500">{{ t('projectInvestment.scopeOfWork') }}:</span>
              <p class="text-gray-700 mt-1 whitespace-pre-wrap">{{ selectedProject?.scope_of_work }}</p>
            </div>
            <div class="sm:col-span-2" v-if="selectedProject?.description">
              <span class="text-gray-500">{{ t('projectInvestment.description') }}:</span>
              <p class="text-gray-700 mt-1">{{ selectedProject?.description }}</p>
            </div>
          </div>
        </div>

    <div v-show="activeTab === 'items'"><slot name="items" /></div>
    <div v-show="activeTab === 'history'"><slot name="history" /></div>
        <!-- Materials Tab -->
        <div v-show="activeTab === 'materials'" class="space-y-4">
          <p class="text-sm text-blue-700">{{ t('projectManual.materialsHelp') }}</p>
          <!-- Materials Stats -->
          <div class="grid grid-cols-2 sm:grid-cols-6 gap-2 text-center text-xs">
            <div class="p-2 bg-gray-50 rounded"><span class="font-bold">{{ materialRows.length }}</span> {{ $t('sales.total') }}</div>
            <div class="p-2 bg-yellow-50 rounded"><span class="font-bold text-yellow-600">{{ materialRowStats.pending || 0 }}</span> {{ $t('labels.pending') }}</div>
            <div class="p-2 bg-blue-50 rounded"><span class="font-bold text-blue-600">{{ materialRowStats.ordered || 0 }}</span> {{ $t('projectInvestment.materials.statusOrdered') }}</div>
            <div class="p-2 bg-amber-50 rounded"><span class="font-bold text-amber-600">{{ materialRowStats.partial || 0 }}</span> {{ t('labels.partial') }}</div>
            <div class="p-2 bg-green-50 rounded"><span class="font-bold text-green-600">{{ materialRowStats.received || 0 }}</span> {{ $t('labels.received') }}</div>
            <div class="p-2 bg-purple-50 rounded"><span class="font-bold text-purple-600">{{ materialRowStats.installed || 0 }}</span> {{ $t('projectInvestment.materials.statusInstalled') }}</div>
          </div>

          <router-link to="/dashboard/deliveries" class="block text-sm text-indigo-600">{{ $t('projectShipping.manualHint') }}</router-link>
          <!-- Add Material -->
          <div class="flex flex-wrap gap-2">
            <input v-model="newMaterialName" type="text" :placeholder="$t('ui.materialName')" class="input flex-1" />
            <input v-model.number="newMaterialQty" type="number" min="1" :placeholder="$t('sales.quantity')" class="input w-20" />
            <input v-model="newMaterialUnit" :placeholder="$t('projectShipping.unit')" class="input w-24" />
            <input v-model.number="newMaterialPrice" type="number" min="0" step="0.01" :placeholder="$t('projectShipping.unitPrice')" :aria-label="$t('projectShipping.unitPrice')" class="input w-40" />
            <button @click="addMaterial" :disabled="!newMaterialName.trim() || newMaterialQty < 1 || newMaterialPrice === null || newMaterialPrice === '' || newMaterialPrice < 0" class="btn-primary px-4">{{ $t('ui.add') }}</button>
          </div>

          <!-- Materials Table -->
          <div v-if="loadingMaterials" class="text-center py-4 text-gray-500">{{ $t('ui.loadingMaterials') }}</div>
          <div v-else-if="materialRows.length" class="overflow-x-auto" data-testid="project-material-table">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
              <th class="px-3 py-2 text-left">{{ t('projectWorkspace.item') }}</th>
              <th class="px-3 py-2 text-center">{{ t('projectInvestment.materials.planned') }}</th>
              <th class="px-3 py-2 text-right">{{ t('projectWorkspace.materialUnitPrice') }}</th>
              <th class="px-3 py-2 text-right">{{ t('projectWorkspace.serviceUnitPrice') }}</th>
              <th class="px-3 py-2 text-right">{{ t('projectWorkspace.serviceValue') }}</th>
              <th class="px-3 py-2 text-right">{{ t('projectShipping.total') }}</th>
              <th class="px-3 py-2 text-center">{{ t('labels.received') }}</th>
              <th class="px-3 py-2 text-center">{{ t('projectInvestment.materials.statusInstalled') }}</th>
              <th class="px-3 py-2 text-center">{{ t('projectInvestment.materials.status') }}</th>
              <th class="px-3 py-2 text-right">{{ t('sales.actions') }}</th>
            </tr></thead>
            <tbody class="divide-y"><tr v-for="row in materialRows" :key="row.id">
              <td class="px-3 py-2 min-w-48"><div class="font-medium">{{ row.primary.name }} <span v-if="!row.material" class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs text-indigo-700">{{ t('projectService.badge') }}</span></div><div class="text-xs text-gray-500">{{ row.primary.specification || row.primary.unit }}</div></td>
              <td class="px-3 py-2 text-center">{{ row.primary.quantity_planned }}</td>
              <td class="px-3 py-2 text-right"><input v-if="row.material" v-model.number="row.material.unit_price" @change="updateMaterialPrice(row.material)" type="number" min="0" step="0.01" :aria-label="t('projectWorkspace.materialUnitPrice')" class="input w-32 text-right" /><span v-else>-</span></td>
              <td class="px-3 py-2 text-right"><input v-if="row.service" v-model.number="row.service.unit_price" @change="updateMaterialPrice(row.service)" type="number" min="0" step="0.01" :aria-label="t('projectWorkspace.serviceUnitPrice')" class="input w-32 text-right" /><span v-else>-</span></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">{{ formatCurrency(row.service?.total_price || 0) }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap">{{ formatCurrency(Number(row.material?.total_price || 0) + Number(row.service?.total_price || 0)) }}</td>
              <td class="px-3 py-2 text-center">{{ row.material ? row.material.quantity_received : '-' }}</td>
              <td class="px-3 py-2 text-center"><input v-model.number="row.primary.quantity_installed" @change="updateMaterialQty(row.primary)" type="number" min="0" :max="row.material ? row.material.quantity_received : row.primary.quantity_planned" :aria-label="t('projectInvestment.materials.statusInstalled')" class="w-16 text-center input py-1 text-sm" /></td>
              <td class="px-3 py-2 text-center"><span :class="getMaterialStatusBadge(row.primary.status)" class="px-2 py-0.5 text-xs rounded">{{ $label(row.primary.status) }}</span></td>
              <td class="px-3 py-2 text-right"><div class="flex justify-end gap-2"><button v-if="row.material" @click="deleteMaterial(row.material)" class="text-xs text-red-600 hover:text-red-800">{{ t('projectWorkspace.deleteMaterial') }}</button><button v-if="row.service" @click="deleteMaterial(row.service)" class="text-xs text-red-600 hover:text-red-800">{{ t('projectWorkspace.deleteService') }}</button></div></td>
            </tr></tbody>
          </table>
          </div>
          <p v-else class="text-center py-8 text-gray-500">{{ $t('projectInvestment.materials.noMaterials') }}</p>
        </div>

        <!-- Progress Tab -->
        <div v-show="activeTab === 'progress'" class="space-y-6">
          <!-- Update Progress -->
          <div class="p-4 bg-gray-50 rounded-lg space-y-4">
            <h4 class="font-semibold text-gray-800">{{ $t('ui.updateProgress') }}</h4>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ $t('ui.deliveryProgress') }} {{ progressForm.delivery }}%</label>
                <input v-model.number="progressForm.delivery" :disabled="selectedProject?.progress_management?.delivery === 'installation_report'" type="range" min="0" max="100" step="5" class="w-full" />
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ $t('ui.installationProgress') }} {{ progressForm.installation }}%</label>
                <input v-model.number="progressForm.installation" :disabled="selectedProject?.progress_management?.installation === 'installation_report'" type="range" min="0" max="100" step="5" class="w-full" />
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.progress.notes') }}</label>
              <textarea v-model="progressForm.notes" rows="2" class="input" :placeholder="$t('projectInvestment.progress.addNotes')"></textarea>
            </div>

            <router-link v-if="selectedProject?.progress_management" :to="{name: 'ProjectInstallation', params: {id: selectedProject.id}}" class="block text-sm text-indigo-700 underline">{{ t('installation.syncedProgressHelp') }}</router-link>
            <button v-if="!allProgressManaged" @click="saveProgress" :disabled="savingProgress" class="btn-primary">
              {{ savingProgress ? $t('sales.saving') : $t('projectInvestment.progress.saveUpdate') }}
            </button>
          </div>

          <!-- Progress History -->
          <div>
            <h4 class="font-semibold text-gray-800 mb-3">{{ $t('ui.progressHistory') }}</h4>
            <div v-if="selectedProject?.progress_logs?.length" class="space-y-2 max-h-64 overflow-y-auto">
              <div v-for="log in selectedProject?.progress_logs" :key="log.id" class="p-3 bg-white rounded border text-sm">
                <div class="flex justify-between items-start">
                  <div>
                    <span :class="getLogTypeBadge(log.type)" class="px-2 py-0.5 text-xs rounded mr-2">{{ $label(log.type) }}</span>
                    <span class="font-medium">{{ log.field_name }}</span>
                    <span class="text-gray-500">: {{ log.old_value || '-' }} → {{ log.new_value }}</span>
                  </div>
                  <span class="text-xs text-gray-400">{{ formatDateTime(log.created_at) }}</span>
                </div>
                <div v-if="log.notes" class="text-gray-600 mt-1 text-xs">{{ log.notes }}</div>
                <div class="text-xs text-gray-400 mt-1">{{ $t('ui.by') }} {{ log.updated_by?.name }}</div>
              </div>
            </div>
            <p v-else class="text-center py-4 text-gray-500">{{ $t('projectInvestment.progress.noHistory') }}</p>
          </div>
        </div>

        <!-- Tasks Tab -->
        <div v-show="activeTab === 'materials'" class="mt-8 space-y-4 border-t border-gray-200 pt-6" data-testid="project-tasks">
          <h3 class="font-semibold">{{ t('projectInvestment.tabs.tasks') }} ({{ taskStats.total || 0 }})</h3>
          <!-- Task Stats -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center text-sm">
            <div class="p-2 bg-gray-50 rounded"><span class="font-bold text-gray-600">{{ taskStats.todo || 0 }}</span> {{ $t('labels.todo') }}</div>
            <div class="p-2 bg-blue-50 rounded"><span class="font-bold text-blue-600">{{ taskStats.in_progress || 0 }}</span> {{ $t('labels.in_progress') }}</div>
            <div class="p-2 bg-green-50 rounded"><span class="font-bold text-green-600">{{ taskStats.completed || 0 }}</span> {{ $t('labels.completed') }}</div>
            <div class="p-2 bg-red-50 rounded"><span class="font-bold text-red-600">{{ taskStats.overdue || 0 }}</span> {{ $t('labels.overdue') }}</div>
          </div>

          <!-- Add Task -->
          <div class="flex gap-2">
            <input v-model="newTaskTitle" @keyup.enter="addTask" type="text" :placeholder="$t('projectInvestment.tasks.addTask')" class="input flex-1" />
            <select v-model="newTaskPriority" class="input w-32">
              <option value="low">{{ $t('labels.low') }}</option>
              <option value="medium">{{ $t('labels.medium') }}</option>
              <option value="high">{{ $t('labels.high') }}</option>
              <option value="urgent">{{ $t('labels.urgent') }}</option>
            </select>
            <button @click="addTask" :disabled="!newTaskTitle.trim()" class="btn-primary px-4">{{ $t('ui.add') }}</button>
          </div>

          <!-- Tasks List -->
          <div v-if="loadingTasks" class="text-center py-4 text-gray-500">{{ $t('ui.loadingTasks') }}</div>
          <div v-else-if="!tasks.length" class="text-center py-8 text-gray-500">{{ $t('projectInvestment.tasks.noTasks') }}</div>
          <div v-else class="space-y-2">
            <div v-for="task in tasks" :key="task.id" class="flex items-center gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100">
              <button @click="toggleTaskStatus(task)" :class="['w-6 h-6 rounded-full border-2 flex items-center justify-center text-xs', 
                task.status === 'completed' ? 'bg-green-500 border-green-500 text-white' : 
                task.status === 'in_progress' ? 'bg-blue-500 border-blue-500 text-white' : 'border-gray-300']">
                {{ task.status === 'completed' ? '✓' : task.status === 'in_progress' ? '►' : '' }}
              </button>
              <div class="flex-1">
                <div :class="['font-medium', task.status === 'completed' ? 'line-through text-gray-400' : '']">{{ task.title }}</div>
                <div class="text-xs text-gray-500 flex gap-2">
                  <span :class="getPriorityBadge(task.priority)">{{ task.priority }}</span>
                  <span v-if="task.due_date" :class="isOverdue(task) ? 'text-red-600' : ''">{{ $t('ui.due') }} {{ formatDate(task.due_date) }}</span>
                  <span v-if="task.assignee">→ {{ task.assignee.name }}</span>
                </div>
              </div>
              <button @click="editTask(task)" class="text-blue-600 hover:text-blue-800 text-sm">{{ $t('common.edit') }}</button>
              <button @click="deleteTask(task)" class="text-red-600 hover:text-red-800 text-sm">×</button>
            </div>
          </div>
        </div>

    <!-- Edit Task Modal -->
    <div v-if="showTaskModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-xl p-6 w-full max-w-md">
        <h3 class="text-xl font-bold mb-4">{{ editingTask ? $t('ui.editTask') : $t('ui.newTask') }}</h3>
        <form @submit.prevent="saveTask" class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.title') }}</label>
            <input v-model="taskForm.title" required class="input" />
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.description') }}</label>
            <textarea v-model="taskForm.description" rows="2" class="input"></textarea>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.materials.status') }}</label>
              <select v-model="taskForm.status" class="input">
                <option value="todo">{{ $t('labels.todo') }}</option>
                <option value="in_progress">{{ $t('labels.in_progress') }}</option>
                <option value="completed">{{ $t('labels.completed') }}</option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('projectInvestment.tasks.priority') }}</label>
              <select v-model="taskForm.priority" class="input">
                <option value="low">{{ $t('labels.low') }}</option>
                <option value="medium">{{ $t('labels.medium') }}</option>
                <option value="high">{{ $t('labels.high') }}</option>
                <option value="urgent">{{ $t('labels.urgent') }}</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $t('ui.dueDate') }}</label>
            <input v-model="taskForm.due_date" type="date" class="input" />
          </div>
          <div v-if="taskError" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm">{{ taskError }}</div>
          <div class="flex justify-end space-x-3 pt-4 border-t">
            <button type="button" @click="showTaskModal = false" class="btn-secondary">{{ $t('common.cancel') }}</button>
            <button type="submit" :disabled="savingTask" class="btn-primary">{{ savingTask ? $t('sales.saving') : $t('common.save') }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { uiText, uiLocale } from '../utils/uiText';

import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../services/api';
import { groupProjectMaterials } from '../utils/projectMaterialRows';
const props = defineProps({ project: { type: Object, required: true } });
const emit = defineEmits(['refresh']);
const { t } = useI18n();
const selectedProject = ref(props.project);
const allProgressManaged = computed(() => ['delivery', 'installation'].every(stage => selectedProject.value?.progress_management?.[stage] === 'installation_report'));
const operationError = ref('');
const formatCurrency = value => new Intl.NumberFormat(uiLocale(), { style: 'currency', currency: 'IDR' }).format(Number(value || 0));
const formatDate = value => value ? new Date(value).toLocaleDateString(uiLocale()) : '-';
// Task Management
const activeTab = ref('overview');
const openMaterials = () => { activeTab.value = 'materials'; loadMaterials(); loadTasks(); };
defineExpose({ openMaterials });
const tasks = ref([]);
const taskStats = ref({});
const loadingTasks = ref(false);
const showTaskModal = ref(false);
const editingTask = ref(null);
const savingTask = ref(false);
const taskError = ref('');
const newTaskTitle = ref('');
const newTaskPriority = ref('medium');

const taskForm = ref({
  title: '',
  description: '',
  status: 'todo',
  priority: 'medium',
  due_date: '',
});

const loadTasks = async () => {
  if (!selectedProject.value) return;
  loadingTasks.value = true;
  try {
    const response = await api.get(`/project-investments/${selectedProject.value.id}/tasks`);
    tasks.value = response.data.tasks || [];
    taskStats.value = response.data.stats || {};
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal memuat tugas.");
  } finally {
    loadingTasks.value = false;
  }
};

const addTask = async () => {
  if (!newTaskTitle.value.trim()) return;
  try {
    await api.post(`/project-investments/${selectedProject.value.id}/tasks`, {
      title: newTaskTitle.value,
      priority: newTaskPriority.value,
    });
    newTaskTitle.value = '';
    newTaskPriority.value = 'medium';
    loadTasks();
  } catch (err) {
    alert(uiText("Gagal menambahkan tugas"));
  }
};

const toggleTaskStatus = async (task) => {
  const nextStatus = {
    todo: 'in_progress',
    in_progress: 'completed',
    completed: 'todo',
  };
  try {
    await api.post(`/project-tasks/${task.id}/status`, { status: nextStatus[task.status] || 'todo' });
    loadTasks();
  } catch (err) {
    alert(uiText("Gagal memperbarui status tugas"));
  }
};

const editTask = (task) => {
  editingTask.value = task;
  taskForm.value = {
    title: task.title,
    description: task.description || '',
    status: task.status,
    priority: task.priority,
    due_date: task.due_date?.slice(0, 10) || '',
  };
  showTaskModal.value = true;
  taskError.value = '';
};

const saveTask = async () => {
  savingTask.value = true;
  taskError.value = '';
  try {
    if (editingTask.value) {
      await api.put(`/project-tasks/${editingTask.value.id}`, taskForm.value);
    } else {
      await api.post(`/project-investments/${selectedProject.value.id}/tasks`, taskForm.value);
    }
    showTaskModal.value = false;
    editingTask.value = null;
    loadTasks();
  } catch (err) {
    taskError.value = err.response?.data?.message || uiText("Gagal menyimpan tugas");
  } finally {
    savingTask.value = false;
  }
};

const deleteTask = async (task) => {
  if (!confirm(uiText("Hapus tugas ini?"))) return;
  try {
    await api.delete(`/project-tasks/${task.id}`);
    loadTasks();
  } catch (err) {
    alert(uiText("Gagal menghapus tugas"));
  }
};

const getPriorityBadge = (priority) => {
  const badges = {
    low: 'text-gray-500',
    medium: 'text-blue-600',
    high: 'text-orange-600',
    urgent: 'text-red-600 font-bold',
  };
  return badges[priority] || '';
};

const isOverdue = (task) => {
  if (!task.due_date || task.status === 'completed') return false;
  return new Date(task.due_date) < new Date();
};

// Materials Management
const materials = ref([]);
const materialRows = computed(() => groupProjectMaterials(materials.value));
const materialRowStats = computed(() => materialRows.value.reduce((stats, row) => { const status = row.primary.status; stats[status] = (stats[status] || 0) + 1; return stats; }, {}));
const loadingMaterials = ref(false);
const newMaterialName = ref('');
const newMaterialQty = ref(1);
const newMaterialPrice = ref(null);
const newMaterialUnit = ref('pcs');

// Progress Management
const progressForm = ref({ delivery: 0, installation: 0, notes: '' });
const savingProgress = ref(false);

const loadMaterials = async () => {
  if (!selectedProject.value) return;
  loadingMaterials.value = true;
  try {
    const response = await api.get(`/project-investments/${selectedProject.value.id}/materials`);
    materials.value = response.data.materials || [];
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal memuat material.");
  } finally {
    loadingMaterials.value = false;
  }
};

const addMaterial = async () => {
  if (!newMaterialName.value.trim() || newMaterialQty.value < 1) return;
  try {
    await api.post(`/project-investments/${selectedProject.value.id}/materials`, {
      name: newMaterialName.value,
      quantity_planned: newMaterialQty.value,
      unit_price: newMaterialPrice.value,
      unit: newMaterialUnit.value,
    });
    newMaterialName.value = '';
    newMaterialQty.value = 1;
    newMaterialPrice.value = null;
    await loadMaterials();
    emit('refresh');
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal menambahkan material");
    await loadMaterials();
  }
};

const updateMaterialPrice = async (material) => {
  operationError.value = '';
  try {
    await api.put(`/project-materials/${material.id}`, { unit_price: material.unit_price });
    await loadMaterials(); emit('refresh');
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal memperbarui material");
    await loadMaterials();
  }
};

const updateMaterialQty = async (material) => {
  try {
    await api.post(`/project-materials/${material.id}/quantities`, {
      quantity_installed: material.quantity_installed,
    });
    await loadMaterials();
    emit('refresh');
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal memperbarui material");
    await loadMaterials();
  }
};

const deleteMaterial = async (material) => {
  if (!confirm(uiText("Hapus material ini?"))) return;
  try {
    await api.delete(`/project-materials/${material.id}`);
    await loadMaterials();
    emit('refresh');
  } catch (err) {
    operationError.value = err.response?.data?.message || uiText("Gagal menghapus material");
    await loadMaterials();
  }
};

const getMaterialStatusBadge = (status) => {
  const badges = {
    pending: 'bg-gray-100 text-gray-600',
    ordered: 'bg-yellow-100 text-yellow-700',
    partial: 'bg-blue-100 text-blue-700',
    received: 'bg-green-100 text-green-700',
    installed: 'bg-purple-100 text-purple-700',
  };
  return badges[status] || 'bg-gray-100 text-gray-600';
};

const saveProgress = async () => {
  if (!selectedProject.value) return;
  savingProgress.value = true;
  try {
    await api.post(`/project-investments/${selectedProject.value.id}/update-progress`, {
      ...(selectedProject.value.progress_management?.delivery === 'installation_report' ? {} : {delivery_progress: progressForm.value.delivery}),
      ...(selectedProject.value.progress_management?.installation === 'installation_report' ? {} : {installation_progress: progressForm.value.installation}),
      notes: progressForm.value.notes,
    });
    progressForm.value.notes = '';
    emit('refresh');
  } catch (err) {
    alert(uiText("Gagal menyimpan progres"));
  } finally {
    savingProgress.value = false;
  }
};

const getLogTypeBadge = (type) => {
  const badges = {
    delivery: 'bg-green-100 text-green-700',
    installation: 'bg-purple-100 text-purple-700',
    status: 'bg-blue-100 text-blue-700',
    material: 'bg-yellow-100 text-yellow-700',
    other: 'bg-gray-100 text-gray-600',
  };
  return badges[type] || 'bg-gray-100 text-gray-600';
};

const formatDateTime = (date) => {
  if (!date) return '-';
  return new Date(date).toLocaleString(uiLocale(), {
    year: 'numeric', month: 'short', day: 'numeric', 
    hour: '2-digit', minute: '2-digit' 
  });
};



watch(() => props.project, value => {
  selectedProject.value = value;
  progressForm.value = { delivery: value.delivery_progress || 0, installation: value.installation_progress || 0, notes: '' };
}, { immediate: true });
watch(() => props.project.id, () => { loadTasks(); loadMaterials(); }, { immediate: true });
</script>
