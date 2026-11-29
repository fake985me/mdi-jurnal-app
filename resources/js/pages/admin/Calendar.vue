<template>
  <div class="space-y-6 min-w-0">
    <!-- DropX Page Header -->
    <PageHeader
      :title="locale === 'id' ? 'Kalender Jadwal' : 'Schedule Calendar'"
      :description="locale === 'id' ? 'Pantau agenda tim, tenggat proyek, tugas Kanban, pengiriman, dan jatuh tempo invoice dalam satu kalender.' : 'Manage team events, project milestones, Kanban tasks, deliveries, and invoice deadlines in one place.'"
    >
      <template #actions>
        <button
          type="button"
          class="btn-primary text-xs sm:text-sm"
          @click="openNewEvent()"
        >
          <PlusIcon class="h-4 w-4" />
          <span>{{ locale === 'id' ? 'Agenda Baru' : 'New Event' }}</span>
        </button>
      </template>
    </PageHeader>

    <!-- Inline Event Form (Zero Popup) -->
    <div
      v-if="formOpen"
      class="rounded-xl border border-primary/30 bg-card p-5 shadow-card animate-fade-in-down"
    >
      <div class="mb-4 flex items-center justify-between gap-2">
        <div>
          <h2 class="text-sm font-semibold text-foreground">
            {{ editingId ? (locale === 'id' ? 'Ubah Agenda Kalender' : 'Edit Calendar Event') : (locale === 'id' ? 'Tambah Agenda Baru' : 'Create Calendar Event') }}
          </h2>
          <p class="text-xs text-muted-foreground">
            {{ locale === 'id' ? 'Tersimpan langsung ke database kalender tim.' : 'Saved directly to the shared workspace calendar.' }}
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

      <form @submit.prevent="submitEvent" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Judul Agenda *' : 'Event Title *' }}
          </label>
          <input
            v-model="form.title"
            type="text"
            required
            class="input h-9"
            :placeholder="locale === 'id' ? 'Contoh: Rapat Kickoff Proyek FTTH' : 'e.g. Project Kickoff Meeting'"
          />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Tanggal *' : 'Date *' }}
          </label>
          <input v-model="form.event_date" type="date" required class="input h-9" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Jam' : 'Time' }}
          </label>
          <input v-model="form.event_time" type="time" class="input h-9" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Label Warna' : 'Color Tag' }}
          </label>
          <select v-model="form.color" class="input h-9 py-1">
            <option value="info">{{ locale === 'id' ? 'Biru (Info / Rapat)' : 'Blue (Info / Meeting)' }}</option>
            <option value="success">{{ locale === 'id' ? 'Hijau (Selesai / Rilis)' : 'Green (Milestone)' }}</option>
            <option value="warning">{{ locale === 'id' ? 'Kuning (Penting / Review)' : 'Amber (Review)' }}</option>
            <option value="destructive">{{ locale === 'id' ? 'Merah (Deadline Mendesak)' : 'Red (Urgent Deadline)' }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Kaitkan Proyek (Opsional)' : 'Link Project (Optional)' }}
          </label>
          <select v-model="form.project_investment_id" class="input h-9 py-1">
            <option :value="null">{{ locale === 'id' ? 'Tanpa Proyek' : 'None' }}</option>
            <option v-for="p in projects" :key="p.id" :value="p.id">
              {{ p.project_code }} — {{ p.project_name }}
            </option>
          </select>
        </div>

        <div class="sm:col-span-2 lg:col-span-4">
          <label class="mb-1 block text-xs font-medium text-foreground">
            {{ locale === 'id' ? 'Catatan' : 'Notes' }}
          </label>
          <input
            v-model="form.notes"
            type="text"
            class="input h-9"
            :placeholder="locale === 'id' ? 'Lokasi, tautan meeting, atau keterangan singkat...' : 'Location, link, or short notes...'"
          />
        </div>

        <div class="sm:col-span-2 flex items-end justify-end gap-2">
          <button type="button" class="btn-outline h-9 text-xs" @click="closeForm">
            {{ $t('common.cancel') }}
          </button>
          <button type="submit" :disabled="saving" class="btn-primary h-9 text-xs">
            {{ saving ? (locale === 'id' ? 'Menyimpan...' : 'Saving...') : (locale === 'id' ? 'Simpan Agenda' : 'Save Event') }}
          </button>
        </div>
      </form>

      <p v-if="feedbackError" class="mt-3 text-xs text-destructive">{{ feedbackError }}</p>
    </div>

    <!-- Filter Source Pills -->
    <div class="flex flex-wrap items-center gap-2">
      <button
        v-for="tab in filterTabs"
        :key="tab.value"
        type="button"
        :class="[
          'rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors',
          sourceFilter === tab.value
            ? 'border-primary bg-primary/10 text-primary font-semibold'
            : 'border-border bg-card text-muted-foreground hover:text-foreground'
        ]"
        @click="sourceFilter = tab.value"
      >
        {{ tab.label }}
        <span class="ml-1 rounded-md bg-muted px-1.5 py-0.5 text-[10px]">{{ tab.count }}</span>
      </button>
    </div>

    <!-- Main DropX Calendar Grid + Sidebar -->
    <div class="grid gap-6 lg:grid-cols-3 min-w-0">
      <!-- Monthly Grid -->
      <div class="lg:col-span-2 rounded-xl border border-border bg-card shadow-card overflow-hidden min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4">
          <div class="flex items-center gap-2.5">
            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
              <CalendarDaysIcon class="h-4 w-4" />
            </div>
            <div>
              <h2 class="text-base font-semibold text-foreground capitalize">{{ monthLabel }}</h2>
              <p v-if="loading" class="text-[11px] text-muted-foreground">
                {{ locale === 'id' ? 'Memuat jadwal...' : 'Loading schedule...' }}
              </p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <button type="button" class="btn-outline h-8 px-3 text-xs" @click="goToday">
              {{ locale === 'id' ? 'Hari Ini' : 'Today' }}
            </button>
            <div class="flex items-center gap-1">
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-border text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label="Previous month"
                @click="moveMonth(-1)"
              >
                <ChevronLeftIcon class="h-4 w-4" />
              </button>
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-border text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label="Next month"
                @click="moveMonth(1)"
              >
                <ChevronRightIcon class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>

        <div class="p-2 sm:p-3 overflow-x-auto">
          <div class="grid grid-cols-7 gap-1 min-w-[520px]">
            <div
              v-for="wd in weekDays"
              :key="wd"
              class="py-1.5 text-center text-[11px] font-semibold uppercase tracking-wider text-muted-foreground"
            >
              {{ wd }}
            </div>

            <div
              v-for="i in firstDayOffset"
              :key="'empty-' + i"
              class="min-h-[88px] rounded-lg bg-muted/25"
            />

            <div
              v-for="day in daysInMonth"
              :key="day"
              class="group flex min-h-[88px] flex-col gap-1 rounded-lg border border-border p-1.5 transition-colors hover:border-primary/40 hover:bg-primary/[0.03]"
              @dblclick="openNewEventForDay(day)"
            >
              <div class="flex items-center justify-between">
                <button
                  type="button"
                  :class="[
                    'flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold transition-colors',
                    isToday(day)
                      ? 'bg-primary text-white'
                      : 'text-foreground group-hover:text-primary'
                  ]"
                  :title="locale === 'id' ? 'Klik untuk tambah agenda di tanggal ini' : 'Add event on this day'"
                  @click="openNewEventForDay(day)"
                >
                  {{ day }}
                </button>
                <span v-if="eventsForDay(day).length > 0" class="flex gap-0.5">
                  <span
                    v-for="(ev, idx) in eventsForDay(day).slice(0, 3)"
                    :key="idx"
                    :class="['h-1.5 w-1.5 rounded-full', colorStyles[ev.color]?.dot || 'bg-primary']"
                  />
                </span>
              </div>

              <div class="flex flex-col gap-1">
                <div
                  v-for="ev in eventsForDay(day).slice(0, 3)"
                  :key="ev.uid"
                  :class="[
                    'flex items-center gap-1 overflow-hidden rounded-md border-l-2 px-1.5 py-0.5 cursor-pointer transition-opacity hover:opacity-85',
                    colorStyles[ev.color]?.chip || colorStyles.info.chip
                  ]"
                  @click="handleEventClick(ev)"
                >
                  <span class="truncate text-[11px] font-medium leading-tight">{{ ev.title }}</span>
                  <span class="ml-auto shrink-0 text-[10px] opacity-75">{{ ev.time }}</span>
                </div>
                <span
                  v-if="eventsForDay(day).length > 3"
                  class="px-1 text-[10px] font-medium text-muted-foreground"
                >
                  +{{ eventsForDay(day).length - 3 }} {{ locale === 'id' ? 'lainnya' : 'more' }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right Sidebar: Summary + Upcoming List -->
      <div class="space-y-6 min-w-0">
        <!-- Monthly Summary Card -->
        <div class="rounded-xl border border-border bg-card p-4 shadow-card">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-foreground">
              {{ locale === 'id' ? 'Ringkasan Bulan Ini' : 'Monthly Summary' }}
            </h3>
            <SparklesIcon class="h-4 w-4 text-primary" />
          </div>
          <div class="mt-4 grid grid-cols-3 gap-2.5">
            <div class="rounded-lg bg-primary/10 p-3">
              <p class="text-[11px] text-muted-foreground">{{ locale === 'id' ? 'Total' : 'Total' }}</p>
              <p class="mt-1 text-lg font-bold text-primary">{{ summary.total }}</p>
            </div>
            <div class="rounded-lg bg-emerald-500/10 p-3">
              <p class="text-[11px] text-muted-foreground">{{ locale === 'id' ? 'Proyek' : 'Projects' }}</p>
              <p class="mt-1 text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ summary.projects }}</p>
            </div>
            <div class="rounded-lg bg-amber-500/10 p-3">
              <p class="text-[11px] text-muted-foreground">{{ locale === 'id' ? 'Operasi' : 'Ops' }}</p>
              <p class="mt-1 text-lg font-bold text-amber-600 dark:text-amber-400">{{ summary.operations }}</p>
            </div>
          </div>
        </div>

        <!-- Upcoming Schedule List -->
        <div class="rounded-xl border border-border bg-card p-4 shadow-card">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-foreground">
              {{ locale === 'id' ? 'Daftar Jadwal Bulan Ini' : 'Scheduled Items' }}
            </h3>
            <span class="rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">
              {{ filteredEvents.length }}
            </span>
          </div>

          <div v-if="filteredEvents.length === 0" class="py-8 text-center text-xs text-muted-foreground">
            {{ locale === 'id' ? 'Belum ada jadwal pada bulan ini. Klik angka tanggal atau tombol Agenda Baru.' : 'No scheduled items this month.' }}
          </div>

          <div v-else class="mt-3 max-h-[420px] space-y-2.5 overflow-y-auto pr-1">
            <div
              v-for="ev in filteredEvents"
              :key="ev.uid"
              class="rounded-lg border border-border p-2.5 transition-colors hover:bg-muted/50"
            >
              <div class="flex items-start gap-2.5">
                <div class="flex h-9 w-9 shrink-0 flex-col items-center justify-center rounded-lg bg-muted text-foreground">
                  <span class="text-[9px] font-semibold uppercase text-muted-foreground">{{ shortMonthName }}</span>
                  <span class="text-xs font-bold leading-none">{{ ev.day }}</span>
                </div>

                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-1.5">
                    <p class="truncate text-xs font-semibold text-foreground">{{ ev.title }}</p>
                    <span :class="['h-2 w-2 shrink-0 rounded-full', colorStyles[ev.color]?.dot || 'bg-primary']" />
                  </div>
                  <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                    <span>{{ ev.time }}</span>
                    <span>&bull;</span>
                    <span class="rounded bg-muted px-1.5 py-0.2 text-[10px] font-medium text-foreground">
                      {{ ev.badge }}
                    </span>
                  </div>
                  <p v-if="ev.notes" class="mt-1 truncate text-[11px] text-muted-foreground">{{ ev.notes }}</p>

                  <!-- Inline Actions -->
                  <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
                    <router-link
                      v-if="ev.href"
                      :to="ev.href"
                      class="font-medium text-primary hover:underline"
                    >
                      {{ locale === 'id' ? 'Buka Detail →' : 'Open →' }}
                    </router-link>

                    <template v-if="ev.editable">
                      <button
                        type="button"
                        class="font-medium text-foreground hover:text-primary"
                        @click="startEditEvent(ev)"
                      >
                        {{ $t('common.edit') }}
                      </button>

                      <template v-if="deletingUid === ev.uid">
                        <button
                          type="button"
                          class="rounded bg-destructive px-2 py-0.5 text-[10px] font-semibold text-white"
                          @click="confirmDeleteEvent(ev)"
                        >
                          {{ locale === 'id' ? 'Ya, Hapus' : 'Confirm' }}
                        </button>
                        <button
                          type="button"
                          class="text-muted-foreground hover:text-foreground"
                          @click="deletingUid = null"
                        >
                          {{ $t('common.cancel') }}
                        </button>
                      </template>
                      <button
                        v-else
                        type="button"
                        class="font-medium text-destructive hover:underline"
                        @click="deletingUid = ev.uid"
                      >
                        {{ $t('common.delete') }}
                      </button>
                    </template>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  CalendarDaysIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  PlusIcon,
  SparklesIcon,
  XMarkIcon,
} from '@heroicons/vue/24/outline'

import api from '../../services/api'
import { uiLocale } from '../../utils/uiText'
import PageHeader from '../../components/ui/PageHeader.vue'

const router = useRouter()
const { locale } = useI18n()

const now = new Date()
const viewYear = ref(now.getFullYear())
const viewMonth = ref(now.getMonth()) // 0-indexed

const loading = ref(false)
const saving = ref(false)
const events = ref([])
const projects = ref([])
const summary = ref({ total: 0, custom: 0, projects: 0, operations: 0 })
const sourceFilter = ref('all')

const formOpen = ref(false)
const editingId = ref(null)
const deletingUid = ref(null)
const feedbackError = ref('')

const form = ref({
  title: '',
  event_date: '',
  event_time: '09:00',
  color: 'info',
  notes: '',
  project_investment_id: null,
})

const colorStyles = {
  info: {
    dot: 'bg-blue-500',
    chip: 'border-blue-500 bg-blue-500/12 text-blue-700 dark:text-blue-300',
  },
  success: {
    dot: 'bg-emerald-500',
    chip: 'border-emerald-500 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
  },
  warning: {
    dot: 'bg-amber-500',
    chip: 'border-amber-500 bg-amber-500/12 text-amber-700 dark:text-amber-300',
  },
  destructive: {
    dot: 'bg-red-500',
    chip: 'border-red-500 bg-red-500/12 text-red-700 dark:text-red-300',
  },
}

const weekDays = computed(() =>
  locale.value === 'id'
    ? ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']
    : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
)

const viewDateObj = computed(() => new Date(viewYear.value, viewMonth.value, 1))
const firstDayOffset = computed(() => viewDateObj.value.getDay())
const daysInMonth = computed(() => new Date(viewYear.value, viewMonth.value + 1, 0).getDate())

const monthLabel = computed(() =>
  viewDateObj.value.toLocaleDateString(uiLocale(), { month: 'long', year: 'numeric' })
)
const shortMonthName = computed(() =>
  viewDateObj.value.toLocaleDateString(uiLocale(), { month: 'short' })
)

const filteredEvents = computed(() => {
  if (sourceFilter.value === 'all') return events.value
  if (sourceFilter.value === 'projects') {
    return events.value.filter((e) => e.source === 'project' || e.source === 'task')
  }
  if (sourceFilter.value === 'operations') {
    return events.value.filter((e) => e.source === 'delivery' || e.source === 'sale')
  }
  return events.value.filter((e) => e.source === sourceFilter.value)
})

const filterTabs = computed(() => [
  { value: 'all', label: locale.value === 'id' ? 'Semua Jadwal' : 'All Schedule', count: events.value.length },
  { value: 'custom', label: locale.value === 'id' ? 'Agenda Tim' : 'Team Events', count: summary.value.custom },
  { value: 'projects', label: locale.value === 'id' ? 'Proyek & Tugas' : 'Projects & Tasks', count: summary.value.projects },
  { value: 'operations', label: locale.value === 'id' ? 'Pengiriman & Invoice' : 'Deliveries & Invoices', count: summary.value.operations },
])

const eventsForDay = (day) => filteredEvents.value.filter((e) => e.day === day)

const isToday = (day) => {
  const t = new Date()
  return (
    t.getFullYear() === viewYear.value &&
    t.getMonth() === viewMonth.value &&
    t.getDate() === day
  )
}

const formatIsoDate = (y, mZero, d) => {
  return `${y}-${String(mZero + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`
}

const loadCalendar = async () => {
  loading.value = true
  try {
    const res = await api.get('/workspace/calendar', {
      params: { year: viewYear.value, month: viewMonth.value + 1 },
    })
    events.value = res.data?.events || []
    projects.value = res.data?.projects || []
    summary.value = res.data?.summary || { total: 0, custom: 0, projects: 0, operations: 0 }
  } catch (err) {
    console.error('Failed to load calendar:', err)
  } finally {
    loading.value = false
  }
}

const moveMonth = (delta) => {
  const next = new Date(viewYear.value, viewMonth.value + delta, 1)
  viewYear.value = next.getFullYear()
  viewMonth.value = next.getMonth()
  loadCalendar()
}

const goToday = () => {
  const t = new Date()
  viewYear.value = t.getFullYear()
  viewMonth.value = t.getMonth()
  loadCalendar()
}

const openNewEvent = () => {
  editingId.value = null
  feedbackError.value = ''
  const todayDay =
    now.getFullYear() === viewYear.value && now.getMonth() === viewMonth.value ? now.getDate() : 1
  form.value = {
    title: '',
    event_date: formatIsoDate(viewYear.value, viewMonth.value, todayDay),
    event_time: '09:00',
    color: 'info',
    notes: '',
    project_investment_id: null,
  }
  formOpen.value = true
}

const openNewEventForDay = (day) => {
  editingId.value = null
  feedbackError.value = ''
  form.value = {
    title: '',
    event_date: formatIsoDate(viewYear.value, viewMonth.value, day),
    event_time: '09:00',
    color: 'info',
    notes: '',
    project_investment_id: null,
  }
  formOpen.value = true
}

const startEditEvent = (ev) => {
  editingId.value = ev.id
  feedbackError.value = ''
  form.value = {
    title: ev.title,
    event_date: ev.date,
    event_time: ev.time || '09:00',
    color: ev.color || 'info',
    notes: ev.notes || '',
    project_investment_id: ev.project_investment_id || null,
  }
  formOpen.value = true
}

const closeForm = () => {
  formOpen.value = false
  editingId.value = null
  feedbackError.value = ''
}

const handleEventClick = (ev) => {
  if (ev.editable) {
    startEditEvent(ev)
  } else if (ev.href) {
    router.push(ev.href)
  }
}

const submitEvent = async () => {
  if (!form.value.title.trim()) return
  saving.value = true
  feedbackError.value = ''
  try {
    if (editingId.value) {
      await api.put(`/workspace/calendar/events/${editingId.value}`, form.value)
    } else {
      await api.post('/workspace/calendar/events', form.value)
    }
    closeForm()
    await loadCalendar()
  } catch (err) {
    feedbackError.value = err.response?.data?.message || 'Gagal menyimpan agenda kalender.'
  } finally {
    saving.value = false
  }
}

const confirmDeleteEvent = async (ev) => {
  try {
    await api.delete(`/workspace/calendar/events/${ev.id}`)
    deletingUid.value = null
    await loadCalendar()
  } catch (err) {
    feedbackError.value = err.response?.data?.message || 'Gagal menghapus agenda.'
  }
}

onMounted(() => {
  loadCalendar()
})
</script>
