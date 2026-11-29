<template>
  <aside :class="[
    'sidebar',
    mobile ? 'sidebar-mobile' : (collapsed ? 'sidebar-collapsed' : 'sidebar-expanded')
  ]">
    <!-- Logo Header -->
    <div :class="[
      'sidebar-header bg-white border-b border-gray-200',
      collapsed && !mobile ? 'justify-center px-2' : 'justify-between px-4'
    ]">
      <div v-if="!collapsed || mobile" class="logo-container">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" class="w-20 h-14 shrink-0" viewBox="0 0.2 2 2">
          <path fill="#3636e0"
            d="M.892 1.548H.678v-.296q0-.034-.008-.047t-.027-.013q-.036 0-.036.061v.296H.394v-.296q0-.034-.008-.047t-.027-.014q-.036 0-.036.061v.296H.11V1.21q0-.092.064-.157T.331.988q.095 0 .17.077Q.585.988.669.988q.107 0 .172.075.051.058.051.17zM1.374.8h.214v.458q0 .126-.069.205-.04.046-.1.073t-.125.027q-.128 0-.215-.083t-.088-.202q0-.116.087-.201t.206-.085l.057.003v.227q-.026-.02-.053-.02-.033 0-.057.023t-.024.056q0 .032.024.055t.059.023q.082 0 .082-.11zm.578.199v.549h-.214V.999zM1.926.786q-.032-.03-.075-.03t-.075.03-.032.07q0 .014.003.026l.006.016q.007.016.021.028.03.028.077.028c.047 0 .057-.009.077-.028q.014-.013.021-.029l.002-.005q.006-.017.006-.037 0-.04-.032-.07m.065.016Q1.973.754 1.928.729T1.834.717q-.046.011-.068.048L1.763.77l-.001.002q.02-.036.066-.045.048-.01.092.014t.064.069q.017.042.001.077.021-.04.004-.087m.043-.02Q2.011.722 1.955.692c-.056-.03-.076-.025-.116-.015q-.056.014-.083.058l-.004.006-.001.002Q1.775.7 1.832.689q.058-.012.114.018t.078.085q.021.051.002.094.025-.049.004-.106" />
        </svg>
      </div>

      <!-- Toggle / Close Button -->
      <button
        type="button"
        class="toggle-btn"
        :aria-label="mobile ? 'Close menu' : 'Toggle sidebar'"
        @click="mobile ? $emit('close') : $emit('toggle')"
      >
        <svg v-if="mobile" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        </svg>
        <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
      </button>
    </div>

    <!-- Navigation Menu -->
    <nav :class="['sidebar-nav', collapsed && !mobile ? 'sidebar-nav-collapsed' : '']">
      <template v-for="section in filteredMenuSections" :key="section.title">
        <SidebarSection :title="section.title" :collapsed="collapsed && !mobile">
          <SidebarMenuItem
            v-for="item in section.items"
            :key="item.name"
            :item="item"
            :collapsed="collapsed && !mobile"
            @navigate="$emit('close')"
          />
        </SidebarSection>
      </template>
    </nav>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SidebarSection from './SidebarSection.vue'
import SidebarMenuItem from './SidebarMenuItem.vue'

const { t } = useI18n()

const props = defineProps({
  collapsed: Boolean,
  mobile: {
    type: Boolean,
    default: false
  },
  isSuperAdmin: Boolean,
  userRole: {
    type: String,
    default: 'admin'
  }
})

defineEmits(['toggle', 'close'])

const menuSections = computed(() => [
  {
    title: t('nav.mainNavigation'),
    items: [
      { name: t('nav.home'), icon: 'home', to: '/', roles: ['admin', 'staff', 'viewer'] },
      { name: t('nav.dashboard'), icon: 'dashboard', to: '/dashboard', roles: ['admin', 'staff', 'viewer'] },
    ]
  },
  {
    title: t('nav.transactions'),
    items: [
      { name: t('nav.sales'), icon: 'chart', to: '/dashboard/sales', roles: ['admin', 'staff'] },
      { name: t('nav.purchases'), icon: 'purchases', to: '/dashboard/purchases', roles: ['admin', 'staff'] },
      { name: t('nav.salesPeople'), icon: 'users', to: '/dashboard/sales-people', roles: ['admin', 'staff'] },
      { name: t('nav.customers'), icon: 'contacts', to: '/dashboard/customers', roles: ['admin', 'staff'] },
      { name: t('nav.suppliers'), icon: 'warehouse', to: '/dashboard/suppliers', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.deliveries'),
    items: [
      { name: t('nav.deliveries'), icon: 'deliveries', to: '/dashboard/deliveries', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.accounting'),
    items: [
      { name: t('nav.accounts'), icon: 'accounts', to: '/dashboard/accounting', roles: ['admin', 'staff'] },
      { name: t('expenses.title'), icon: 'wallet', to: '/dashboard/expenses', roles: ['admin', 'staff'] },
      { name: t('nav.accountingTransactions'), icon: 'table', to: '/dashboard/accounting/transactions', roles: ['admin', 'staff'] },
      { name: t('nav.bankAccounts'), icon: 'wallet', to: '/dashboard/bank-accounts', roles: ['admin', 'staff'] },
      { name: t('nav.taxRates'), icon: 'tax', to: '/dashboard/tax-rates', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.products'),
    items: [
      { name: t('nav.productList'), icon: 'products', to: '/dashboard/products', roles: ['admin', 'staff'] },
      { name: t('nav.history'), icon: 'history', to: '/dashboard/history', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.inventory'),
    items: [
      { name: t('nav.stocksOverview'), icon: 'stock', to: '/dashboard/stock', roles: ['admin', 'staff'] },
      { name: t('nav.assetManagement'), icon: 'table', to: '/dashboard/assets', roles: ['admin', 'staff'] },
      { name: t('nav.warehouses'), icon: 'warehouse', to: '/dashboard/warehouses', roles: ['admin', 'staff'] },
      { name: t('nav.stockTransfers'), icon: 'transfer', to: '/dashboard/stock-transfers', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.services'),
    items: [
      { name: t('nav.warranties'), icon: 'forms', to: '/dashboard/warranties', roles: ['admin', 'staff'] },
      { name: t('nav.warrantiesCopy'), icon: 'forms', to: '/dashboard/warranties-copy', roles: ['admin', 'staff'] },
      { name: t('nav.lendings'), icon: 'components', to: '/dashboard/lendings', roles: ['admin', 'staff'] },
      { name: t('nav.rmaManagement'), icon: 'elements', to: '/dashboard/rmas', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.projects'),
    items: [
      { name: t('projectsPage.title'), icon: 'chart', to: '/dashboard/projects', roles: ['admin', 'staff'] },
      { name: t('nav.msaProject'), icon: 'settings', to: '/dashboard/msa-projects', roles: ['admin', 'staff'] },
    ]
  },
  {
    title: t('nav.cms'),
    items: [
      { name: t('nav.siteSettings'), to: '/dashboard/cms/settings', roles: ['admin'], icon: 'settings' },
      { name: t('nav.websiteContent'), to: '/dashboard/cms/website-content', roles: ['admin'], icon: 'pages' },
    ]
  },
  {
    title: t('nav.administration'),
    items: [
      { name: t('nav.userManagement'), icon: 'users', to: '/dashboard/users', roles: ['admin'], superAdminOnly: true }
    ]
  }
])

const filteredMenuSections = computed(() => {
  return menuSections.value
    .map(section => ({
      ...section,
      items: section.items.filter(item => {
        if (item.superAdminOnly && !props.isSuperAdmin) return false
        if (props.isSuperAdmin) return true
        return item.roles?.includes(props.userRole)
      })
    }))
    .filter(section => section.items.length > 0)
})
</script>

<style scoped>
.sidebar {
  height: 100dvh;
  background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
  border-right: 1px solid #e5e7eb;
  flex-direction: column;
  transition: width 0.25s ease;
  z-index: 40;
  overflow: hidden;
}

.sidebar-expanded {
  width: 248px;
}

@media (min-width: 1280px) {
  .sidebar-expanded {
    width: 256px;
  }
}

.sidebar-collapsed {
  width: 72px;
}

.sidebar-mobile {
  display: flex;
  width: min(272px, 82vw);
  height: 100dvh;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15);
}

.sidebar-header {
  display: flex;
  align-items: center;
  height: 56px;
  min-height: 56px;
  flex-shrink: 0;
}

@media (min-width: 640px) {
  .sidebar-header {
    height: 64px;
    min-height: 64px;
  }
}

.logo-container {
  display: flex;
  align-items: center;
  overflow: hidden;
}

.toggle-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 8px;
  background: #f3f4f6;
  border: none;
  color: #4b5563;
  cursor: pointer;
  transition: all 0.15s ease;
  flex-shrink: 0;
}

.toggle-btn:hover {
  background: #e5e7eb;
  color: #2f62a0;
}

.sidebar-nav {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  overflow-x: hidden;
  padding: 0.5rem 0;
  margin-left: 8px;
}

.sidebar-nav-collapsed {
  margin-left: 0;
}

/* Custom scrollbar */
.sidebar-nav::-webkit-scrollbar {
  width: 4px;
}

.sidebar-nav::-webkit-scrollbar-track {
  background: transparent;
}

.sidebar-nav::-webkit-scrollbar-thumb {
  background: #d1d5db;
  border-radius: 4px;
}

.sidebar-nav::-webkit-scrollbar-thumb:hover {
  background: #9ca3af;
}
</style>
