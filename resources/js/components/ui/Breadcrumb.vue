<template>
  <nav v-if="crumbs.length > 0" aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
    <router-link
      to="/dashboard"
      aria-label="Dashboard Home"
      class="inline-flex items-center gap-1 rounded-md px-1 py-0.5 transition-colors hover:text-foreground"
    >
      <HomeIcon class="h-3.5 w-3.5" />
    </router-link>

    <span v-for="crumb in crumbs" :key="crumb.href" class="inline-flex items-center gap-1 min-w-0">
      <ChevronRightIcon class="h-3.5 w-3.5 shrink-0 opacity-60" aria-hidden="true" />
      <span
        v-if="crumb.isLast"
        aria-current="page"
        class="font-medium text-foreground truncate max-w-[200px] sm:max-w-[300px]"
      >
        {{ crumb.label }}
      </span>
      <router-link
        v-else-if="crumb.isLink"
        :to="crumb.href"
        class="transition-colors hover:text-foreground truncate max-w-[160px]"
      >
        {{ crumb.label }}
      </router-link>
      <span v-else class="truncate max-w-[160px]">
        {{ crumb.label }}
      </span>
    </span>
  </nav>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { HomeIcon, ChevronRightIcon } from '@heroicons/vue/24/outline'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const segmentLabels = computed(() => ({
  dashboard: t('nav.dashboard'),
  products: t('nav.productList'),
  categories: t('pageTitles.Categories') !== 'pageTitles.Categories' ? t('pageTitles.Categories') : 'Categories',
  stock: t('nav.stocksOverview'),
  sales: t('nav.sales'),
  purchases: t('nav.purchases'),
  expenses: t('expenses.title'),
  'sales-people': t('nav.salesPeople'),
  customers: t('nav.customers'),
  suppliers: t('nav.suppliers'),
  warranties: t('nav.warranties'),
  'warranties-copy': t('nav.warrantiesCopy'),
  lendings: t('nav.lendings'),
  rmas: t('nav.rmaManagement'),
  projects: t('projectsPage.title'),
  'project-investments': t('projectsPage.title'),
  installation: 'Installation & RAB',
  'msa-projects': t('nav.msaProject'),
  assets: t('nav.assetManagement'),
  warehouses: t('nav.warehouses'),
  'stock-transfers': t('nav.stockTransfers'),
  deliveries: t('nav.deliveries'),
  history: t('nav.history'),
  accounting: t('nav.accounts'),
  transactions: t('nav.accountingTransactions'),
  'bank-accounts': t('nav.bankAccounts'),
  'tax-rates': t('nav.taxRates'),
  payroll: t('nav.payroll') !== 'nav.payroll' ? t('nav.payroll') : 'Penggajian & Absensi',
  cms: t('nav.cms'),
  'website-content': t('nav.websiteContent'),
  settings: t('nav.siteSettings'),
  users: t('nav.userManagement'),
  calendar: t('nav.calendar') !== 'nav.calendar' ? t('nav.calendar') : 'Calendar',
  kanban: t('nav.kanban') !== 'nav.kanban' ? t('nav.kanban') : 'Kanban Board',
  create: t('common.create') !== 'common.create' ? t('common.create') : 'Create',
  new: t('common.create') !== 'common.create' ? t('common.create') : 'New',
  edit: t('common.edit') !== 'common.edit' ? t('common.edit') : 'Edit',
  view: t('common.view') !== 'common.view' ? t('common.view') : 'Detail',
}))

const knownRoutes = computed(() => {
  const paths = new Set()
  router.getRoutes().forEach((r) => {
    if (!r.path.includes(':')) {
      paths.add(r.path)
    }
  })
  return paths
})

const crumbs = computed(() => {
  const segments = route.path.split('/').filter(Boolean)
  if (segments.length === 0) return []

  // Skip leading "dashboard" when already inside /dashboard/... since Home icon points to /dashboard
  const startIdx = segments[0] === 'dashboard' && segments.length > 1 ? 1 : 0
  const sliced = segments.slice(startIdx)

  return sliced.map((segment, idx) => {
    const fullSegments = segments.slice(0, startIdx + idx + 1)
    const href = '/' + fullSegments.join('/')
    const isLast = idx === sliced.length - 1
    let label = segmentLabels.value[segment]

    if (!label) {
      if (/^\d+$/.test(segment)) {
        label = `#${segment}`
      } else {
        label = segment.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
      }
    }

    // Use translated pageTitle on the leaf route when available and non-numeric
    if (isLast && route.name && !/^\d+$/.test(segment)) {
      const translated = t(`pageTitles.${String(route.name)}`)
      if (translated && translated !== `pageTitles.${String(route.name)}`) {
        label = translated
      }
    }

    return {
      label,
      href,
      isLast,
      isLink: !isLast && knownRoutes.value.has(href),
    }
  })
})
</script>
