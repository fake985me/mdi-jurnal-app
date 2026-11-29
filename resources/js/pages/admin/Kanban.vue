<template>
  <div class="space-y-6 min-w-0">
    <!-- DropX Page Header -->
    <PageHeader
      :title="locale === 'id' ? 'Kanban Board Tugas' : 'Kanban Task Board'"
      :description="locale === 'id' ? 'Kelola progres tugas proyek & operasional dengan tarik-lepas (drag & drop) ala DropX Admin.' : 'Manage project and operational tasks with drag and drop.'"
    >
      <template #actions>
        <button
          type="button"
          class="btn-primary text-xs sm:text-sm"
          @click="openCreateTask('todo')"
        >
          <PlusIcon class="h-4 w-4" />
          <span>{{ locale === 'id' ? 'Tambah Tugas' : 'Add Task' }}</span>
        </button>
      </template>
    </PageHeader>

    <!-- Filter & Search Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3.5 shadow-card">
      <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[220px]">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
          <MagnifyingGlassIcon class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
          <input
            v-model="searchQuery"
            type="text"
            class="input h-9 pl-9 text-xs"
            :placeholder="locale === 'id' ? 'Cari judul tugas atau PIC...' : 'Search tasks or assignee...'"
          />
        </div>

        <select v-model="selectedProject" @change="loadKanban" class="input h-9 w-auto min-w-[180px] py-1 text-xs">
          <option value="">{{ locale === 'id' ? 'Semua Proyek & Umum' : 'All Projects & General' }}</option>
          <option value="general">{{ locale === 'id' ? 'Tugas Umum (Tanpa Proyek)' : 'General Tasks' }}</option>
          <option v-for="prj in projects" :key="prj.id" :value="String(prj.id)">
            {{ prj.project_code }} — {{ prj.project_name }}
          </option>
        </select>

        <select v-model="selectedPriority" class="input h-9 w-auto min-w-[130px] py-1 text-xs">
          <option value="">{{ locale === 'id' ? 'Semua Prioritas' : 'All Priorities' }}</option>
          <option value="urgent">Urgent</option>
          <option value="high">High</option>
          <option value="medium">Medium</option>
          <option value="low">Low</option>
        </select>
      </div>

      <div class="flex items-center gap-2 text-xs text-muted-foreground">
        <span>{{ filteredTasks.length }} {{ locale === 'id' ? 'tugas' : 'tasks' }}</span>
      </div>
    </div>

    <!-- Inline Task Create / Edit Panel (Zero Popup) -->
    <div
      v-if="formOpen"
      class="rounded-xl border border-primary/30 bg-card p-5 shadow-card animate-fade-in-down"
    >
      <div class="mb-4 flex items-center justify-between gap-2">
        <div>
          <h2 class="text-sm font-semibold text-foreground">
            {{ editingTask ? (locale === 'id' ? 'Ubah Tugas Kanban' : 'Edit Kanban Task') : (locale === 'id' ? 'Buat Tugas Baru' : 'New Kanban Task') }}
          </h2>
          <p class="text-xs text-muted-foreground">
            {{ locale === 'id' ? 'Tersinkronisasi otomatis dengan tab Tasks pada detail Proyek dan Kalender Jadwal.' : 'Automatically synced with Project Tasks and Schedule Calendar.' }}
          </p>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
          @click="closeForm"
        >
          <XMarkIcon class="h-4 w-4" />
        </button>
      </div>

      <form @submit.prevent="saveTask" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Judul Tugas *' : 'Task Title *' }}
          </label>
          <input
            v-model="form.title"
            type="text"
            required
            class="input h-9"
            :placeholder="locale === 'id' ? 'Contoh: Instalasi OLT & Patchcord POP' : 'e.g. Configure OLT Chassis'"
          />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Proyek' : 'Project' }}
          </label>
          <select v-model="form.project_investment_id" class="input h-9 py-1">
            <option :value="null">{{ locale === 'id' ? 'Tugas Umum (Internal)' : 'General Task' }}</option>
            <option v-for="prj in projects" :key="prj.id" :value="prj.id">
              {{ prj.project_code }} — {{ prj.project_name }}
            </option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Kolom Status' : 'Stage' }}
          </label>
          <select v-model="form.status" class="input h-9 py-1">
            <option value="todo">To Do</option>
            <option value="in_progress">In Progress</option>
            <option value="in_review">In Review</option>
            <option value="completed">Completed</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Prioritas' : 'Priority' }}
          </label>
          <select v-model="form.priority" class="input h-9 py-1">
            <option value="low">Low</option>
            <option value="medium">Medium</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Tenggat Waktu' : 'Due Date' }}
          </label>
          <input v-model="form.due_date" type="date" class="input h-9" />
        </div>

        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Penanggung Jawab (PIC)' : 'Assignee' }}
          </label>
          <select v-model="form.assigned_to" class="input h-9 py-1">
            <option :value="null">{{ locale === 'id' ? 'Belum Ditentukan' : 'Unassigned' }}</option>
            <option v-for="u in users" :key="u.id" :value="u.id">
              {{ u.name }} ({{ u.role }})
            </option>
          </select>
        </div>

        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Deskripsi Singkat' : 'Description' }}
          </label>
          <input
            v-model="form.description"
            type="text"
            class="input h-9"
            :placeholder="locale === 'id' ? 'Catatan teknis atau kriteria selesai...' : 'Technical notes or acceptance criteria...'"
          />
        </div>

        <div class="sm:col-span-2 flex items-end justify-end gap-2">
          <button type="button" class="btn-outline h-9 text-xs" @click="closeForm">
            {{ $t('common.cancel') }}
          </button>
          <button type="submit" :disabled="saving" class="btn-primary h-9 text-xs">
            {{ saving ? (locale === 'id' ? 'Menyimpan...' : 'Saving...') : (locale === 'id' ? 'Simpan Tugas' : 'Save Task') }}
          </button>
        </div>
      </form>

      <p v-if="feedbackError" class="mt-3 text-xs text-destructive">{{ feedbackError }}</p>
    </div>

    <!-- 4-Column DropX Kanban Board -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4 min-w-0">
      <div
        v-for="col in boardColumns"
        :key="col.status"
        :class="[
          'flex flex-col rounded-xl border bg-card shadow-card transition-colors min-h-[380px]',
          dragOverStatus === col.status ? 'border-primary ring-2 ring-primary/20' : 'border-border'
        ]"
        @dragover.prevent="onDragOver(col.status)"
        @dragleave="onDragLeave(col.status)"
        @drop.prevent="onDropToColumn(col.status)"
      >
        <!-- Column Header -->
        <div class="flex items-center justify-between border-b border-border px-4 py-3.5">
          <div class="flex items-center gap-2">
            <span :class="['rounded-md px-2 py-0.5 text-xs font-bold', col.badgeClass]">
              {{ tasksByColumn(col.status).length }}
            </span>
            <h2 class="text-sm font-semibold text-foreground">{{ col.title }}</h2>
          </div>

          <button
            type="button"
            class="rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-primary"
            :title="`${locale === 'id' ? 'Tambah di' : 'Add to'} ${col.title}`"
            @click="openCreateTask(col.status)"
          >
            <PlusIcon class="h-4 w-4" />
          </button>
        </div>

        <!-- Column Cards -->
        <div class="flex-1 space-y-3 p-3.5">
          <div
            v-for="task in tasksByColumn(col.status)"
            :key="task.id"
            draggable="true"
            class="group rounded-lg border border-border bg-background/70 p-3.5 transition-all hover:border-primary/40 hover:shadow-card cursor-grab active:cursor-grabbing"
            @dragstart="onDragStart(task)"
            @dragend="draggingTask = null"
          >
            <!-- Project Tag + Priority -->
            <div class="mb-2 flex items-center justify-between gap-1.5">
              <router-link
                v-if="task.project"
                :to="`/dashboard/projects/${task.project.id}`"
                class="truncate rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:underline max-w-[150px]"
              >
                {{ task.project.project_code }}
              </router-link>
              <span
                v-else
                class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
              >
                {{ locale === 'id' ? 'Umum' : 'General' }}
              </span>

              <span :class="['rounded-md px-1.5 py-0.5 text-[10px] font-semibold uppercase', priorityClass(task.priority)]">
                {{ task.priority }}
              </span>
            </div>

            <!-- Title & Description -->
            <p class="text-sm font-semibold text-foreground leading-snug">{{ task.title }}</p>
            <p v-if="task.description" class="mt-1 line-clamp-2 text-xs text-muted-foreground">
              {{ task.description }}
            </p>

            <!-- Footer: Assignee + Due Date -->
            <div class="mt-3 flex items-center justify-between gap-2 border-t border-border/60 pt-2.5">
              <div class="flex items-center gap-1.5 min-w-0">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-primary to-purple-500 text-[10px] font-bold text-white">
                  {{ initials(task.assignee?.name || 'U') }}
                </span>
                <span class="truncate text-[11px] text-muted-foreground max-w-[100px]">
                  {{ task.assignee?.name || (locale === 'id' ? 'Belum ada PIC' : 'Unassigned') }}
                </span>
              </div>

              <span
                v-if="task.due_date"
                class="shrink-0 text-[11px] text-muted-foreground font-mono"
              >
                {{ String(task.due_date).slice(0, 10) }}
              </span>
            </div>

            <!-- Inline Quick Controls (Edit / Move / Inline Delete) -->
            <div class="mt-2.5 flex items-center justify-between gap-1 pt-1 text-[11px]">
              <div class="flex items-center gap-1">
                <button
                  v-if="prevColumn(col.status)"
                  type="button"
                  class="rounded border border-border px-1.5 py-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                  :title="locale === 'id' ? 'Geser ke kiri' : 'Move back'"
                  @click="quickMoveTask(task, prevColumn(col.status))"
                >
                  ←
                </button>
                <button
                  v-if="nextColumn(col.status)"
                  type="button"
                  class="rounded border border-border px-1.5 py-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                  :title="locale === 'id' ? 'Geser ke kanan' : 'Move forward'"
                  @click="quickMoveTask(task, nextColumn(col.status))"
                >
                  →
                </button>
              </div>

              <div class="flex items-center gap-2">
                <button
                  type="button"
                  class="font-medium text-muted-foreground hover:text-primary"
                  @click="startEditTask(task)"
                >
                  {{ $t('common.edit') }}
                </button>

                <template v-if="deletingId === task.id">
                  <button
                    type="button"
                    class="rounded bg-destructive px-1.5 py-0.5 text-[10px] font-semibold text-white"
                    @click="confirmDeleteTask(task)"
                  >
                    {{ locale === 'id' ? 'Ya, Hapus' : 'Confirm' }}
                  </button>
                  <button
                    type="button"
                    class="text-muted-foreground hover:text-foreground"
                    @click="deletingId = null"
                  >
                    {{ $t('common.cancel') }}
                  </button>
                </template>
                <button
                  v-else
                  type="button"
                  class="font-medium text-destructive/80 hover:text-destructive"
                  @click="deletingId = task.id"
                >
                  {{ $t('common.delete') }}
                </button>
              </div>
            </div>
          </div>

          <!-- Empty Column Placeholder -->
          <div
            v-if="tasksByColumn(col.status).length === 0 && !loading"
            class="flex h-28 flex-col items-center justify-center rounded-lg border border-dashed border-border text-center p-3"
          >
            <p class="text-xs text-muted-foreground">
              {{ locale === 'id' ? 'Tarik tugas ke sini atau klik +' : 'Drop task here or click +' }}
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { PlusIcon, MagnifyingGlassIcon, XMarkIcon } from '@heroicons/vue/24/outline'

import api from '../../services/api'
import PageHeader from '../../components/ui/PageHeader.vue'

const { locale } = useI18n()

const loading = ref(false)
const saving = ref(false)
const tasks = ref([])
const projects = ref([])
const users = ref([])

const searchQuery = ref('')
const selectedProject = ref('')
const selectedPriority = ref('')

const formOpen = ref(false)
const editingTask = ref(null)
const deletingId = ref(null)
const feedbackError = ref('')

const draggingTask = ref(null)
const dragOverStatus = ref(null)

const form = ref({
  title: '',
  description: '',
  project_investment_id: null,
  status: 'todo',
  priority: 'medium',
  due_date: '',
  assigned_to: null,
})

const columnOrder = ['todo', 'in_progress', 'in_review', 'completed']

const boardColumns = computed(() => [
  {
    status: 'todo',
    title: locale.value === 'id' ? 'Rencana (To Do)' : 'To Do',
    badgeClass: 'bg-muted text-foreground',
  },
  {
    status: 'in_progress',
    title: locale.value === 'id' ? 'Dikerjakan' : 'In Progress',
    badgeClass: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
  },
  {
    status: 'in_review',
    title: locale.value === 'id' ? 'Uji / Review' : 'In Review',
    badgeClass: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
  },
  {
    status: 'completed',
    title: locale.value === 'id' ? 'Selesai (Done)' : 'Done',
    badgeClass: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
  },
])

const filteredTasks = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  return tasks.value.filter((t) => {
    if (t.status === 'cancelled') return false
    if (selectedPriority.value && t.priority !== selectedPriority.value) return false
    if (q) {
      const hay = `${t.title} ${t.description || ''} ${t.assignee?.name || ''} ${t.project?.project_code || ''} ${t.project?.project_name || ''}`.toLowerCase()
      if (!hay.includes(q)) return false
    }
    return true
  })
})

const tasksByColumn = (status) => filteredTasks.value.filter((t) => t.status === status)

const prevColumn = (status) => {
  const idx = columnOrder.indexOf(status)
  return idx > 0 ? columnOrder[idx - 1] : null
}

const nextColumn = (status) => {
  const idx = columnOrder.indexOf(status)
  return idx >= 0 && idx < columnOrder.length - 1 ? columnOrder[idx + 1] : null
}

const priorityClass = (priority) => {
  switch (priority) {
    case 'urgent':
    case 'high':
      return 'bg-red-500/12 text-red-600 dark:text-red-300'
    case 'medium':
      return 'bg-amber-500/12 text-amber-600 dark:text-amber-300'
    default:
      return 'bg-muted text-muted-foreground'
  }
}

const initials = (name) => {
  const parts = String(name || 'U').trim().split(/\s+/)
  if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase()
  return parts[0].slice(0, 2).toUpperCase()
}

const loadKanban = async () => {
  loading.value = true
  try {
    const params = {}
    if (selectedProject.value) params.project_id = selectedProject.value
    const res = await api.get('/workspace/kanban', { params })
    tasks.value = res.data?.tasks || []
    projects.value = res.data?.projects || []
    users.value = res.data?.users || []
  } catch (err) {
    console.error('Failed to load kanban board:', err)
  } finally {
    loading.value = false
  }
}

const openCreateTask = (defaultStatus = 'todo') => {
  editingTask.value = null
  feedbackError.value = ''
  const defaultProject =
    selectedProject.value && selectedProject.value !== 'general'
      ? Number(selectedProject.value)
      : null
  form.value = {
    title: '',
    description: '',
    project_investment_id: defaultProject,
    status: defaultStatus,
    priority: 'medium',
    due_date: '',
    assigned_to: null,
  }
  formOpen.value = true
}

const startEditTask = (task) => {
  editingTask.value = task
  feedbackError.value = ''
  form.value = {
    title: task.title,
    description: task.description || '',
    project_investment_id: task.project_investment_id || null,
    status: task.status || 'todo',
    priority: task.priority || 'medium',
    due_date: task.due_date ? String(task.due_date).slice(0, 10) : '',
    assigned_to: task.assigned_to || null,
  }
  formOpen.value = true
}

const closeForm = () => {
  formOpen.value = false
  editingTask.value = null
  feedbackError.value = ''
}

const saveTask = async () => {
  if (!form.value.title.trim()) return
  saving.value = true
  feedbackError.value = ''
  try {
    const payload = {
      ...form.value,
      due_date: form.value.due_date || null,
    }
    if (editingTask.value) {
      await api.put(`/project-tasks/${editingTask.value.id}`, payload)
    } else {
      await api.post('/workspace/kanban/tasks', payload)
    }
    closeForm()
    await loadKanban()
  } catch (err) {
    feedbackError.value = err.response?.data?.message || 'Gagal menyimpan tugas.'
  } finally {
    saving.value = false
  }
}

const quickMoveTask = async (task, targetStatus) => {
  if (!targetStatus || task.status === targetStatus) return
  const prev = task.status
  task.status = targetStatus
  try {
    await api.post(`/project-tasks/${task.id}/status`, { status: targetStatus })
  } catch {
    task.status = prev
  }
}

const onDragStart = (task) => {
  draggingTask.value = task
}

const onDragOver = (status) => {
  dragOverStatus.value = status
}

const onDragLeave = (status) => {
  if (dragOverStatus.value === status) {
    dragOverStatus.value = null
  }
}

const onDropToColumn = async (targetStatus) => {
  dragOverStatus.value = null
  const task = draggingTask.value
  draggingTask.value = null
  if (!task || task.status === targetStatus) return
  await quickMoveTask(task, targetStatus)
}

const confirmDeleteTask = async (task) => {
  try {
    await api.delete(`/project-tasks/${task.id}`)
    deletingId.value = null
    tasks.value = tasks.value.filter((t) => t.id !== task.id)
  } catch (err) {
    feedbackError.value = err.response?.data?.message || 'Gagal menghapus tugas.'
  }
}

onMounted(() => {
  loadKanban()
})
</script>
