<template>
  <div class="space-y-6 min-w-0">
    <!-- DropX Page Header -->
    <PageHeader
      :title="welcomeHeading"
      :description="currentDate"
      :show-breadcrumb="false"
    >
      <template #actions>
        <router-link to="/dashboard/projects/new" class="btn-outline text-xs sm:text-sm">
          <BriefcaseIcon class="h-4 w-4 text-primary" />
          <span>{{ locale === 'id' ? 'Proyek Baru' : 'New Project' }}</span>
        </router-link>
        <router-link to="/dashboard/sales/create" class="btn-primary text-xs sm:text-sm">
          <PlusIcon class="h-4 w-4" />
          <span>{{ locale === 'id' ? 'Penjualan Baru' : 'New Sale' }}</span>
        </router-link>
      </template>
    </PageHeader>

    <!-- 4 DropX Gradient KPI Cards -->
    <div class="stagger grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <GradientCard
        :title="$t('sales.grandTotal')"
        :value="'Rp ' + formatRp(salesGrandTotal)"
        :subtitle="`${salesData.length} ${$t('ui.transactions2')}`"
        variant="primary"
        to="/dashboard/sales"
      >
        <template #icon>
          <BanknotesIcon class="h-4 w-4 text-white" />
        </template>
      </GradientCard>

      <GradientCard
        :title="$t('dashboard.totalProducts')"
        :value="stats.totalProducts ?? 0"
        :subtitle="defaultWarehouseName || (locale === 'id' ? 'Katalog aktif' : 'Active catalog')"
        variant="success"
        to="/dashboard/products"
      >
        <template #icon>
          <CubeIcon class="h-4 w-4 text-white" />
        </template>
      </GradientCard>

      <GradientCard
        :title="locale === 'id' ? 'Proyek Aktif' : 'Active Projects'"
        :value="activeProjectsCount"
        :subtitle="`${projectsData.length} ${locale === 'id' ? 'total proyek terdaftar' : 'registered projects'}`"
        variant="ocean"
        to="/dashboard/projects"
      >
        <template #icon>
          <BriefcaseIcon class="h-4 w-4 text-white" />
        </template>
      </GradientCard>

      <GradientCard
        :title="$t('dashboard.lowStock')"
        :value="stats.lowStockItems ?? 0"
        :subtitle="`${stats.pendingSales ?? 0} ${locale === 'id' ? 'penjualan pending' : 'pending sales'}`"
        variant="sunset"
        to="/dashboard/stock"
      >
        <template #icon>
          <ExclamationTriangleIcon class="h-4 w-4 text-white" />
        </template>
      </GradientCard>
    </div>

    <!-- DropX Quick Module Hub -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-8">
      <router-link
        v-for="shortcut in quickModules"
        :key="shortcut.to"
        :to="shortcut.to"
        class="group flex flex-col justify-between rounded-xl border border-border bg-card p-3.5 shadow-card transition-all duration-150 hover:border-primary/40 hover:shadow-dropdown"
      >
        <div class="flex items-center justify-between">
          <div :class="['flex h-8 w-8 items-center justify-center rounded-lg', shortcut.iconBg]">
            <component :is="shortcut.icon" :class="['h-4 w-4', shortcut.iconColor]" />
          </div>
          <ArrowUpRightIcon class="h-3.5 w-3.5 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-hover:text-primary" />
        </div>
        <div class="mt-3 min-w-0">
          <p class="truncate text-xs font-semibold text-foreground">{{ shortcut.title }}</p>
          <p class="truncate text-[11px] text-muted-foreground">{{ shortcut.desc }}</p>
        </div>
      </router-link>
    </div>

    <!-- Middle Analytics Row: Sales Statistics + Recent Activity / Project Progress -->
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-12 min-w-0">
      <!-- Sales Statistics & 6-Month Bar -->
      <div class="xl:col-span-8 rounded-xl border border-border bg-card shadow-card overflow-hidden min-w-0 flex flex-col">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
          <div class="min-w-0">
            <h2 class="text-sm font-semibold text-foreground">{{ $t('ui.salesStatistics') }}</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">{{ $t('ui.summaryByTransactionStatus') }}</p>
          </div>
          <div class="text-left sm:text-right">
            <p class="text-[11px] uppercase tracking-wider text-muted-foreground">{{ $t('sales.grandTotal') }}</p>
            <p class="text-base sm:text-lg font-bold text-primary">Rp {{ formatRp(salesGrandTotal) }}</p>
          </div>
        </div>

        <div class="flex-1 p-5 flex flex-col gap-6">
          <div class="flex flex-col lg:flex-row items-center gap-6 min-w-0">
            <!-- Donut Ring -->
            <div class="relative shrink-0 h-34 w-34">
              <svg viewBox="0 0 36 36" class="h-full w-full -rotate-90">
                <circle
                  cx="18"
                  cy="18"
                  r="15.9"
                  fill="none"
                  class="stroke-muted"
                  stroke-width="3.8"
                />
                <template v-if="salesData.length">
                  <circle
                    v-for="(seg, i) in donutSegments"
                    :key="i"
                    cx="18"
                    cy="18"
                    r="15.9"
                    fill="none"
                    :stroke="seg.color"
                    stroke-width="3.8"
                    :stroke-dasharray="seg.dash + ' ' + (100 - seg.dash)"
                    :stroke-dashoffset="-seg.offset"
                    stroke-linecap="butt"
                    style="transition: stroke-dasharray 0.7s ease"
                  />
                </template>
              </svg>
              <div class="absolute inset-0 flex flex-col items-center justify-center">
                <span class="text-2xl font-bold text-foreground">{{ salesData.length }}</span>
                <span class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                  {{ $t('ui.transactions2') }}
                </span>
              </div>
            </div>

            <!-- 3 Status Cards -->
            <div class="grid flex-1 w-full grid-cols-1 gap-3 sm:grid-cols-3 min-w-0">
              <div
                v-for="stat in salesStats"
                :key="stat.key"
                :class="['flex flex-col justify-between rounded-xl border p-3.5 transition-colors min-w-0', stat.cardClass]"
              >
                <div class="flex items-center justify-between gap-2">
                  <span :class="['text-[11px] font-semibold uppercase tracking-wider truncate', stat.textClass]">
                    {{ $ui(stat.label) }}
                  </span>
                  <span :class="['rounded-md px-1.5 py-0.5 text-[11px] font-bold', stat.badgeClass]">
                    {{ salesData.length ? Math.round((stat.count / salesData.length) * 100) : 0 }}%
                  </span>
                </div>
                <div class="mt-2">
                  <p class="text-xl font-bold text-foreground">{{ stat.count }}</p>
                  <p class="mt-0.5 truncate text-xs text-muted-foreground">Rp {{ formatRp(stat.total) }}</p>
                </div>
              </div>
            </div>
          </div>

          <!-- 6-Month Activity Bar Strip -->
          <div class="border-t border-border pt-4">
            <div class="mb-3 flex items-center justify-between">
              <span class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                {{ $t('ui.last6Months') }}
              </span>
              <router-link to="/dashboard/sales" class="text-xs font-medium text-primary hover:underline">
                {{ locale === 'id' ? 'Lihat Semua Penjualan →' : 'View All Sales →' }}
              </router-link>
            </div>
            <div class="grid grid-cols-6 gap-2.5 items-end h-20">
              <div
                v-for="(m, i) in monthlySales"
                :key="i"
                class="flex flex-col items-center justify-end gap-1.5 h-full min-w-0"
              >
                <span class="text-[10px] font-semibold text-muted-foreground">{{ m.count }}</span>
                <div class="w-full bg-muted rounded-md h-12 flex items-end overflow-hidden">
                  <div
                    class="w-full rounded-md bg-primary/80 hover:bg-primary transition-all duration-300"
                    :style="{ height: `${Math.max(12, m.pct)}%` }"
                    :title="`${m.label}: ${m.count}`"
                  />
                </div>
                <span class="text-[11px] text-muted-foreground truncate">{{ m.shortLabel }}</span>
              </div>
            </div>
          </div>

          <div v-if="salesLoading" class="text-center text-xs text-muted-foreground">
            <span class="mr-2 inline-block h-3.5 w-3.5 animate-spin rounded-full border-2 border-primary/30 border-t-primary align-middle" />
            {{ $t('ui.loadingSalesData') }}
          </div>
        </div>
      </div>

      <!-- Recent Activity & Active Project Progress -->
      <div class="xl:col-span-4 rounded-xl border border-border bg-card shadow-card overflow-hidden min-w-0 flex flex-col">
        <div class="flex items-center justify-between border-b border-border px-5 py-4">
          <div>
            <h2 class="text-sm font-semibold text-foreground">
              {{ locale === 'id' ? 'Aktivitas & Progres Proyek' : 'Recent Activity & Projects' }}
            </h2>
            <p class="mt-0.5 text-xs text-muted-foreground">
              {{ locale === 'id' ? 'Transaksi dan progres instalasi terbaru' : 'Latest invoices and project milestones' }}
            </p>
          </div>
          <router-link to="/dashboard/projects" class="text-xs font-medium text-primary hover:underline">
            {{ locale === 'id' ? 'Semua' : 'All' }}
          </router-link>
        </div>

        <div class="flex-1 divide-y divide-border/70 p-4 space-y-3 overflow-y-auto max-h-95">
          <!-- Active Projects Progress -->
          <div v-if="recentProjects.length" class="space-y-3 pb-3">
            <div v-for="prj in recentProjects" :key="'prj-' + prj.id" class="space-y-1.5">
              <div class="flex items-center justify-between gap-2 text-xs">
                <router-link
                  :to="`/dashboard/projects/${prj.id}`"
                  class="font-semibold text-foreground hover:text-primary truncate"
                >
                  {{ prj.project_name || prj.project_code }}
                </router-link>
                <span class="shrink-0 font-mono text-[11px] font-semibold text-primary">
                  {{ Number(prj.overall_progress ?? prj.installation_progress ?? 0) }}%
                </span>
              </div>
              <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                <div
                  class="h-full rounded-full bg-linear-to-r from-primary to-emerald-500 transition-all duration-500"
                  :style="{ width: `${Math.min(100, Math.max(4, Number(prj.overall_progress ?? prj.installation_progress ?? 0)))}%` }"
                />
              </div>
            </div>
          </div>

          <!-- Latest Sales Feed -->
          <div v-if="recentSales.length" class="space-y-2.5 pt-1">
            <router-link
              v-for="sale in recentSales"
              :key="'sale-' + sale.id"
              :to="`/dashboard/sales/${sale.id}/view`"
              class="flex items-center justify-between gap-3 rounded-lg p-2 transition-colors hover:bg-muted"
            >
              <div class="flex items-center gap-2.5 min-w-0">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                  <ShoppingCartIcon class="h-4 w-4" />
                </div>
                <div class="min-w-0">
                  <p class="truncate text-xs font-semibold text-foreground">
                    {{ sale.invoice_number || `#${sale.id}` }}
                  </p>
                  <p class="truncate text-[11px] text-muted-foreground">
                    {{ sale.customer_name || sale.customer?.name || '-' }}
                  </p>
                </div>
              </div>
              <div class="text-right shrink-0">
                <p class="text-xs font-semibold text-foreground">
                  Rp {{ formatRp(sale.grand_total || sale.total_amount) }}
                </p>
                <div class="mt-1 flex justify-end gap-1">
                  <span
                    :class="[
                      'inline-block rounded-md px-1.5 py-0.5 text-[10px] font-semibold capitalize',
                      sale.status === 'completed'
                        ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-300'
                        : sale.status === 'cancelled'
                          ? 'bg-red-500/12 text-red-600 dark:text-red-300'
                          : 'bg-amber-500/12 text-amber-600 dark:text-amber-300'
                    ]"
                  >
                    {{ sale.status }}
                  </span>
                  <span
                    :class="paymentStageClass(sale)"
                    class="inline-block rounded-md px-1.5 py-0.5 text-[10px] font-semibold"
                  >
                    {{ $t(`salesBilling.paymentStage.${paymentStage(sale)}`) }}
                  </span>
                </div>
              </div>
            </router-link>
          </div>

          <div
            v-if="!recentProjects.length && !recentSales.length && !salesLoading"
            class="py-10 text-center text-xs text-muted-foreground"
          >
            {{ $t('common.noData') }}
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Grid: Warehouse Stock Report + Top Products Chart -->
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-12 min-w-0">
      <!-- Stock Report Table -->
      <div class="xl:col-span-7 rounded-xl border border-border bg-card shadow-card overflow-hidden min-w-0 flex flex-col">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
          <div class="min-w-0">
            <h2 class="text-sm font-semibold text-foreground">{{ $t('dashboard.stockReport') }}</h2>
            <p class="mt-0.5 text-xs text-muted-foreground truncate">
              {{ defaultWarehouseName ? defaultWarehouseName : $t('dashboard.topProducts') }}
            </p>
          </div>
          <router-link to="/dashboard/stock" class="text-xs font-medium text-primary hover:underline">
            {{ locale === 'id' ? 'Kelola Stok →' : 'Manage Stock →' }}
          </router-link>
        </div>

        <div class="overflow-x-auto min-w-0 flex-1">
          <table class="data-table w-full min-w-135">
            <thead>
              <tr class="border-b border-border bg-muted/50 text-left">
                <th class="px-5 py-3">{{ $t('dashboard.sku') }}</th>
                <th class="px-4 py-3">{{ $t('dashboard.productName') }}</th>
                <th class="px-4 py-3">{{ $t('dashboard.category') }}</th>
                <th class="px-4 py-3">{{ $t('dashboard.subcategory') }}</th>
                <th class="px-4 py-3 text-right">{{ $t('dashboard.quantity') }}</th>
                <th class="px-5 py-3 text-right">{{ $t('dashboard.updated') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-border/70">
              <tr
                v-for="(item, index) in stockReports"
                :key="index"
                class="hover:bg-muted/50"
              >
                <td class="px-5 py-3">
                  <span class="rounded-md bg-muted px-2 py-0.5 font-mono text-xs text-foreground">
                    {{ item.code }}
                  </span>
                </td>
                <td class="px-4 py-3 text-sm font-medium text-foreground">{{ item.unit }}</td>
                <td class="px-4 py-3 text-xs">
                  <div v-if="item.categories && item.categories.length" class="flex flex-wrap gap-1">
                    <span
                      v-for="(cat, i) in item.categories"
                      :key="i"
                      class="rounded-md bg-blue-500/12 px-2 py-0.5 text-[11px] font-medium text-blue-700 dark:text-blue-300"
                    >
                      {{ cat }}
                    </span>
                  </div>
                  <span v-else class="text-muted-foreground">-</span>
                </td>
                <td class="px-4 py-3 text-xs">
                  <div v-if="item.subcategories && item.subcategories.length" class="flex flex-wrap gap-1">
                    <span
                      v-for="(sub, i) in item.subcategories"
                      :key="i"
                      class="rounded-md bg-purple-500/12 px-2 py-0.5 text-[11px] font-medium text-purple-700 dark:text-purple-300"
                    >
                      {{ sub }}
                    </span>
                  </div>
                  <span v-else class="text-muted-foreground">-</span>
                </td>
                <td class="px-4 py-3 text-right">
                  <span
                    :class="[
                      'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold',
                      Number(item.value) <= 0
                        ? 'bg-red-500/12 text-red-600 dark:text-red-300'
                        : Number(item.value) <= 5
                          ? 'bg-amber-500/12 text-amber-600 dark:text-amber-300'
                          : 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-300'
                    ]"
                  >
                    {{ item.value }}
                  </span>
                </td>
                <td class="px-5 py-3 text-right text-xs text-muted-foreground whitespace-nowrap">
                  {{ $date(item.date) }}
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="!stockReports.length" class="py-10 text-center text-xs text-muted-foreground">
            {{ $t('dashboard.noStockData') }}
          </div>
        </div>

        <!-- Pagination -->
        <div
          v-if="stockPagination.last_page > 1"
          class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-5 py-3"
        >
          <p class="text-xs text-muted-foreground">
            {{ $t('nav.pages') }} {{ stockPagination.current_page }} {{ $t('sales.of') }} {{ stockPagination.last_page }}
            <span>({{ stockPagination.total }} {{ $t('ui.products3') }})</span>
          </p>
          <div class="flex gap-1.5">
            <button
              type="button"
              @click="changeStockPage(stockPagination.current_page - 1)"
              :disabled="stockPagination.current_page <= 1"
              class="btn-outline h-8 px-3 text-xs"
            >
              {{ $t('ui.prev') }}
            </button>
            <button
              type="button"
              @click="changeStockPage(stockPagination.current_page + 1)"
              :disabled="stockPagination.current_page >= stockPagination.last_page"
              class="btn-outline h-8 px-3 text-xs"
            >
              {{ $t('ui.next') }}
            </button>
          </div>
        </div>
      </div>

      <!-- Top Products Bar Chart -->
      <div class="xl:col-span-5 rounded-xl border border-border bg-card shadow-card p-5 min-w-0 flex flex-col">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
          <div class="min-w-0">
            <h2 class="text-sm font-semibold text-foreground">{{ $t('ui.topProducts') }}</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">{{ $t('ui.unitsSoldThisPeriod') }}</p>
          </div>
          <select
            v-model="selectedCategory"
            @change="loadDashboardData"
            class="h-8 rounded-lg border border-input bg-background px-2.5 text-xs text-foreground focus:border-primary focus:outline-none max-w-45"
          >
            <option :value="null">{{ $t('ui.allCategories') }}</option>
            <option v-for="category in categories" :key="category.id" :value="category.id">
              {{ category.name }}
            </option>
          </select>
        </div>

        <div class="min-w-0 flex-1 flex items-center justify-center">
          <div v-if="themedStockChartOptions && stockChartSeries.length" class="w-full min-w-0">
            <VueApexCharts
              type="bar"
              height="280"
              :options="themedStockChartOptions"
              :series="localizedStockChartSeries"
            />
          </div>
          <div v-else class="flex h-48 items-center justify-center text-xs text-muted-foreground">
            <p>{{ $t('common.noData') }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import VueApexCharts from 'vue3-apexcharts'
import {
  PlusIcon,
  BriefcaseIcon,
  BanknotesIcon,
  CubeIcon,
  ExclamationTriangleIcon,
  ArrowUpRightIcon,
  ShoppingCartIcon,
  ShoppingBagIcon,
  TruckIcon,
  ArchiveBoxIcon,
  TagIcon,
  CalendarDaysIcon,
  ViewColumnsIcon,
} from '@heroicons/vue/24/outline'

import { uiText, uiLocale } from '../../utils/uiText'
import api from '../../services/api'
import { useAuthStore } from '../../stores/auth'
import { useThemeStore } from '../../stores/theme'
import PageHeader from '../../components/ui/PageHeader.vue'
import GradientCard from '../../components/ui/GradientCard.vue'

const { t, locale } = useI18n()
const authStore = useAuthStore()
const themeStore = useThemeStore()

const salesData = ref([])
const projectsData = ref([])
const salesLoading = ref(true)

const stats = ref({})
const stockChartCategories = ref([])
const stockChartSeries = ref([])
const localizedStockChartSeries = computed(() =>
  stockChartSeries.value.map((series) => ({
    ...series,
    name: uiText(series.name),
  }))
)
const stockReports = ref([])
const categories = ref([])
const selectedCategory = ref(null)
const defaultWarehouseName = ref('')
const stockCurrentPage = ref(1)
const stockPagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
})

const welcomeHeading = computed(() => {
  const firstName = (authStore.user?.name || '').split(' ')[0]
  return firstName ? `${t('dashboard.welcomeBack')}, ${firstName}` : t('dashboard.welcomeBack')
})

const currentDate = computed(() => {
  return new Date().toLocaleDateString(uiLocale(), {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  })
})

const quickModules = computed(() => [
  {
    title: t('nav.sales'),
    desc: locale.value === 'id' ? 'Invoice & kasir' : 'Invoices & POS',
    to: '/dashboard/sales',
    icon: ShoppingCartIcon,
    iconBg: 'bg-indigo-500/12',
    iconColor: 'text-indigo-500',
  },
  {
    title: t('nav.purchases'),
    desc: locale.value === 'id' ? 'PO & supplier' : 'PO & vendors',
    to: '/dashboard/purchases',
    icon: ShoppingBagIcon,
    iconBg: 'bg-emerald-500/12',
    iconColor: 'text-emerald-500',
  },
  {
    title: locale.value === 'id' ? 'Proyek & RAB' : 'Projects & RAB',
    desc: locale.value === 'id' ? 'Instalasi & progres' : 'Budget & progress',
    to: '/dashboard/projects',
    icon: BriefcaseIcon,
    iconBg: 'bg-cyan-500/12',
    iconColor: 'text-cyan-500',
  },
  {
    title: t('nav.deliveries'),
    desc: locale.value === 'id' ? 'Surat jalan & SN' : 'Dispatch & SN',
    to: '/dashboard/deliveries',
    icon: TruckIcon,
    iconBg: 'bg-amber-500/12',
    iconColor: 'text-amber-500',
  },
  {
    title: t('nav.stocksOverview'),
    desc: locale.value === 'id' ? 'Stok per gudang' : 'Warehouse stock',
    to: '/dashboard/stock',
    icon: ArchiveBoxIcon,
    iconBg: 'bg-blue-500/12',
    iconColor: 'text-blue-500',
  },
  {
    title: locale.value === 'id' ? 'Kategori' : 'Categories',
    desc: locale.value === 'id' ? 'Subkategori produk' : 'Product taxonomy',
    to: '/dashboard/categories',
    icon: TagIcon,
    iconBg: 'bg-purple-500/12',
    iconColor: 'text-purple-500',
  },
  {
    title: locale.value === 'id' ? 'Kalender' : 'Calendar',
    desc: locale.value === 'id' ? 'Jadwal & deadline' : 'Events & deadlines',
    to: '/dashboard/calendar',
    icon: CalendarDaysIcon,
    iconBg: 'bg-pink-500/12',
    iconColor: 'text-pink-500',
  },
  {
    title: 'Kanban',
    desc: locale.value === 'id' ? 'Papan tugas proyek' : 'Project task board',
    to: '/dashboard/kanban',
    icon: ViewColumnsIcon,
    iconBg: 'bg-orange-500/12',
    iconColor: 'text-orange-500',
  },
])

const activeProjectsCount = computed(() => {
  return projectsData.value.filter(
    (p) => !['completed', 'cancelled'].includes(String(p.status || '').toLowerCase())
  ).length
})

const recentProjects = computed(() => projectsData.value.slice(0, 3))
const recentSales = computed(() => salesData.value.slice(0, 4))

const salesStats = computed(() => [
  {
    key: 'pending',
    label: uiText('Menunggu'),
    color: '#3b82f6',
    cardClass: 'border-blue-500/20 bg-blue-500/6',
    textClass: 'text-blue-600 dark:text-blue-400',
    badgeClass: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
    count: salesData.value.filter((s) => s.status === 'pending').length,
    total: salesData.value
      .filter((s) => s.status === 'pending')
      .reduce((a, x) => a + Number(x.grand_total || x.total_amount || 0), 0),
  },
  {
    key: 'completed',
    label: uiText('Selesai'),
    color: '#10b981',
    cardClass: 'border-emerald-500/20 bg-emerald-500/6',
    textClass: 'text-emerald-600 dark:text-emerald-400',
    badgeClass: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    count: salesData.value.filter((s) => s.status === 'completed').length,
    total: salesData.value
      .filter((s) => s.status === 'completed')
      .reduce((a, x) => a + Number(x.grand_total || x.total_amount || 0), 0),
  },
  {
    key: 'cancelled',
    label: uiText('Dibatalkan'),
    color: '#ef4444',
    cardClass: 'border-red-500/20 bg-red-500/6',
    textClass: 'text-red-600 dark:text-red-400',
    badgeClass: 'bg-red-500/15 text-red-700 dark:text-red-300',
    count: salesData.value.filter((s) => s.status === 'cancelled').length,
    total: salesData.value
      .filter((s) => s.status === 'cancelled')
      .reduce((a, x) => a + Number(x.grand_total || x.total_amount || 0), 0),
  },
])

const salesGrandTotal = computed(() =>
  salesData.value.reduce((a, x) => a + Number(x.grand_total || x.total_amount || 0), 0)
)

const donutSegments = computed(() => {
  const total = salesData.value.length
  if (!total) return []
  let offset = 0
  return salesStats.value.map((s) => {
    const pct = (s.count / total) * 100
    const seg = { color: s.color, dash: pct, offset }
    offset += pct
    return seg
  })
})

const monthlySales = computed(() => {
  const now = new Date()
  const months = []
  for (let i = 5; i >= 0; i--) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0')
    months.push({
      key,
      label: d.toLocaleDateString(uiLocale(), { month: 'long', year: 'numeric' }),
      shortLabel: d.toLocaleDateString(uiLocale(), { month: 'short' }),
      count: salesData.value.filter((s) => s.sale_date && s.sale_date.startsWith(key)).length,
    })
  }
  const maxCount = Math.max(1, ...months.map((m) => m.count))
  return months.map((m) => ({ ...m, pct: Math.round((m.count / maxCount) * 100) }))
})

const themedStockChartOptions = computed(() => {
  if (!stockChartCategories.value.length && !stockChartSeries.value.length) return null
  const isDark = themeStore.isDark
  return {
    chart: {
      type: 'bar',
      toolbar: { show: false },
      height: 280,
      fontFamily: 'inherit',
      background: 'transparent',
    },
    theme: {
      mode: isDark ? 'dark' : 'light',
    },
    plotOptions: {
      bar: {
        horizontal: false,
        columnWidth: '38%',
        borderRadius: 6,
        borderRadiusApplication: 'end',
      },
    },
    colors: [isDark ? '#818cf8' : '#6366f1'],
    dataLabels: { enabled: false },
    stroke: { show: false },
    grid: {
      borderColor: isDark ? '#334155' : '#e5e7eb',
      strokeDashArray: 4,
    },
    xaxis: {
      categories: stockChartCategories.value,
      labels: {
        style: {
          fontSize: '11px',
          colors: isDark ? '#94a3b8' : '#6b7280',
        },
      },
      axisBorder: { show: false },
      axisTicks: { show: false },
    },
    yaxis: {
      labels: {
        style: {
          colors: isDark ? '#94a3b8' : '#6b7280',
        },
      },
    },
    tooltip: {
      theme: isDark ? 'dark' : 'light',
      y: {
        formatter: (val) => val + ' ' + uiText('unit'),
      },
    },
    legend: { show: false },
  }
})

const formatRp = (n) => Number(n || 0).toLocaleString(uiLocale())

const paymentStage = (sale) => {
  const status = sale.payment_status || 'open'
  if (status === 'cancelled' || status === 'overdue' || status === 'paid') return status

  const paidPayments = (sale.payments || []).filter((payment) => payment.status === 'paid')
  if (!paidPayments.length) return 'open'
  if (Number(sale.balance_due || 0) <= 0) return 'paid'

  const lastPaymentType = paidPayments[paidPayments.length - 1]?.payment_type
  if (lastPaymentType === 'dp') return 'dp'
  if (lastPaymentType === 'termin') return 'termin'
  return Number(sale.amount_paid || 0) > 0 ? 'partial' : 'open'
}

const paymentStageClass = (sale) => {
  const stage = paymentStage(sale)
  if (stage === 'paid') return 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-300'
  if (stage === 'overdue' || stage === 'cancelled') return 'bg-red-500/12 text-red-600 dark:text-red-300'
  if (stage === 'dp' || stage === 'termin' || stage === 'partial') return 'bg-amber-500/12 text-amber-600 dark:text-amber-300'
  return 'bg-slate-500/12 text-slate-600 dark:text-slate-300'
}

const loadSalesAndProjects = async () => {
  salesLoading.value = true
  try {
    const [salesRes, prjRes] = await Promise.allSettled([
      api.get('/sales', { params: { per_page: 1000 } }),
      api.get('/project-investments', { params: { per_page: 50 } }),
    ])
    if (salesRes.status === 'fulfilled') {
      salesData.value = salesRes.value.data?.data || salesRes.value.data || []
    }
    if (prjRes.status === 'fulfilled') {
      projectsData.value = prjRes.value.data?.data || prjRes.value.data || []
    }
  } catch (e) {
    console.error('Failed to load sales/projects for dashboard:', e)
  } finally {
    salesLoading.value = false
  }
}

const loadCategories = async () => {
  try {
    const response = await api.get('/categories')
    categories.value = response.data || []
  } catch (error) {
    console.error('Gagal memuat kategori:', error)
  }
}

const loadDashboardData = async () => {
  try {
    const statsResponse = await api.get('/dashboard/stats')
    stats.value = statsResponse.data || {}

    const params = selectedCategory.value ? { category_id: selectedCategory.value } : {}
    const stockResponse = await api.get('/dashboard/stock-chart', { params })
    stockChartCategories.value = stockResponse.data?.categories || []
    stockChartSeries.value = stockResponse.data?.series || []

    await loadStockReports(stockCurrentPage.value)
  } catch (error) {
    console.error('Gagal memuat data dasbor:', error)
  }
}

const loadStockReports = async (page = 1) => {
  try {
    const response = await api.get('/dashboard/stock-report', {
      params: { page, per_page: 10 },
    })
    const stocks = response.data?.data || []

    if (response.data?.warehouse) {
      defaultWarehouseName.value = response.data.warehouse.name
    }

    if (response.data?.pagination) {
      stockPagination.value = response.data.pagination
    }

    stockReports.value = stocks.map((stock) => {
      const categoryPairs = stock.product?.category_pairs || []
      return {
        code: stock.product?.sku || 'N/A',
        value: stock.quantity,
        unit: stock.product?.title || stock.product?.name || uiText('Tidak Diketahui'),
        categories: categoryPairs.map((p) => p.category_name).filter(Boolean),
        subcategories: categoryPairs.map((p) => p.sub_category_name).filter(Boolean),
        date: stock.last_updated,
      }
    })
  } catch (error) {
    console.error('Gagal memuat laporan stok:', error)
  }
}

const changeStockPage = (page) => {
  stockCurrentPage.value = page
  loadStockReports(page)
}

onMounted(async () => {
  await Promise.all([loadCategories(), loadDashboardData(), loadSalesAndProjects()])
})
</script>
