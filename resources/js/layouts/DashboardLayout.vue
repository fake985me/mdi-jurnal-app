<template>
  <div class="dropx-shell flex h-dvh w-full max-w-full overflow-hidden bg-background text-foreground">
    <!-- Desktop Sidebar -->
    <Sidebar
      class="hidden lg:flex shrink-0"
      :collapsed="sidebarCollapsed"
      :is-super-admin="authStore.isSuperAdmin"
      :user-role="authStore.user?.role"
      @toggle="toggleSidebar"
    />

    <!-- Mobile & Tablet Drawer Sidebar -->
    <MobileSidebar
      v-if="mobileOpen"
      :is-super-admin="authStore.isSuperAdmin"
      :user-role="authStore.user?.role"
      @close="mobileOpen = false"
    />

    <!-- Main Content Column -->
    <div class="flex flex-1 min-w-0 h-dvh flex-col overflow-hidden">
      <!-- DropX Admin Sticky Header -->
      <header class="sticky top-0 z-30 shrink-0 border-b border-border/80 bg-card/95 px-4 backdrop-blur supports-backdrop-filter:bg-card/85 lg:px-5">
        <div class="flex h-17 items-center gap-2.5 sm:gap-3">
          <!-- Mobile Sidebar Trigger -->
          <button
            type="button"
            class="lg:hidden flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border/80 bg-background text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary"
            aria-label="Open navigation menu"
            @click="mobileOpen = true"
          >
            <Bars3Icon class="h-5 w-5" />
          </button>

          <!-- Desktop Collapse Trigger -->
          <button
            type="button"
            class="hidden lg:flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border/80 bg-background text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary"
            :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            @click="toggleSidebar"
          >
            <ChevronDoubleRightIcon v-if="sidebarCollapsed" class="h-4 w-4" />
            <ChevronDoubleLeftIcon v-else class="h-4 w-4" />
          </button>

          <!-- Global Command Search (Ctrl + K) -->
          <div ref="searchRootRef" class="relative flex-1 min-w-0 max-w-xl">
            <div
              v-if="searchOpen"
              class="flex h-10 w-full items-center gap-2 rounded-xl border border-primary/40 bg-background px-3 shadow-card ring-4 ring-primary/10"
            >
              <MagnifyingGlassIcon class="h-4 w-4 shrink-0 text-primary" />
              <input
                ref="searchInputRef"
                v-model="searchQuery"
                type="text"
                :placeholder="locale === 'id' ? 'Cari menu, modul, proyek, penjualan...' : 'Search dashboards, modules, actions...'"
                class="flex-1 min-w-0 bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground"
                @keydown.down.prevent="moveSearchCursor(1)"
                @keydown.up.prevent="moveSearchCursor(-1)"
                @keydown.enter.prevent="selectHighlightedSearch"
                @keydown.esc.prevent="closeSearch"
              />
              <button
                type="button"
                class="rounded-md px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                @click="closeSearch"
              >
                Esc
              </button>
            </div>

            <button
              v-else
              type="button"
              class="flex h-10 w-full items-center gap-2 rounded-xl border border-border/80 bg-background px-3 text-sm text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:text-foreground"
              @click="openSearch"
            >
              <MagnifyingGlassIcon class="h-4 w-4 shrink-0" />
              <span class="hidden flex-1 truncate text-left sm:inline">
                {{ locale === 'id' ? 'Cari modul, transaksi, stok, proyek...' : 'Search modules, sales, stock, projects...' }}
              </span>
              <span class="flex-1 truncate text-left text-xs sm:hidden">
                {{ pageTitle }}
              </span>
              <kbd class="ml-auto hidden rounded-md border border-border bg-muted px-1.5 py-0.5 text-[11px] font-semibold text-muted-foreground sm:inline">
                Ctrl K
              </kbd>
            </button>

            <!-- Search Results Dropdown -->
            <div
              v-if="searchOpen"
              class="absolute left-0 right-0 top-full z-50 mt-2 max-h-95 overflow-y-auto rounded-xl border border-border bg-card p-2 shadow-dropdown animate-fade-in-down"
            >
              <template v-if="filteredSearchItems.length > 0">
                <p class="px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                  {{ locale === 'id' ? 'Navigasi & Pintasan Cepat' : 'Navigation & Quick Actions' }}
                </p>
                <button
                  v-for="(entry, idx) in filteredSearchItems"
                  :key="entry.to + entry.name"
                  type="button"
                  :class="[
                    'flex w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left text-sm transition-colors',
                    idx === searchCursor
                      ? 'bg-primary/10 text-primary font-medium'
                      : 'text-foreground hover:bg-muted'
                  ]"
                  @mouseenter="searchCursor = idx"
                  @click="navigateFromSearch(entry)"
                >
                  <component :is="entry.icon" class="h-4 w-4 shrink-0 text-muted-foreground" />
                  <div class="flex-1 min-w-0">
                    <p class="truncate text-sm">{{ entry.name }}</p>
                    <p class="truncate text-[11px] text-muted-foreground">{{ entry.group }}</p>
                  </div>
                  <span class="rounded-md bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">
                    {{ entry.to }}
                  </span>
                </button>
              </template>
              <div v-else class="px-3 py-6 text-center text-xs text-muted-foreground">
                {{ locale === 'id' ? 'Tidak ada menu yang cocok dengan pencarian Anda.' : 'No matching modules found.' }}
              </div>
            </div>
          </div>

          <!-- Right Action Controls -->
          <div class="ml-auto flex items-center gap-1.5 sm:gap-2 shrink-0">
            <!-- Language Switcher -->
            <LanguageSwitcher />

            <!-- Fullscreen Toggle -->
            <button
              type="button"
              class="hidden md:flex h-9 w-9 items-center justify-center rounded-lg border border-border/80 bg-background text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary"
              aria-label="Toggle fullscreen"
              :title="isFullscreen ? 'Exit Fullscreen' : 'Fullscreen'"
              @click="toggleFullscreen"
            >
              <ArrowsPointingInIcon v-if="isFullscreen" class="h-4 w-4" />
              <ArrowsPointingOutIcon v-else class="h-4 w-4" />
            </button>

            <!-- Light / Dark Theme Toggle -->
            <button
              type="button"
              class="flex h-9 w-9 items-center justify-center rounded-lg border border-border/80 bg-background text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary"
              aria-label="Toggle theme"
              :title="themeStore.isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
              @click="themeStore.toggleTheme()"
            >
              <SunIcon v-if="themeStore.isDark" class="h-4 w-4 text-amber-400" />
              <MoonIcon v-else class="h-4 w-4" />
            </button>

            <!-- Live Notifications Dropdown -->
            <div ref="notifRootRef" class="relative">
              <button
                type="button"
                class="relative flex h-9 w-9 items-center justify-center rounded-lg border border-border/80 bg-background text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary"
                aria-label="Notifications"
                @click="toggleNotifications"
              >
                <BellIcon class="h-4 w-4" />
                <span
                  v-if="totalAlertCount > 0"
                  class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full border-2 border-card bg-destructive"
                />
              </button>

              <div
                v-if="notifOpen"
                class="absolute right-0 top-full z-50 mt-2 w-72 sm:w-80 rounded-xl border border-border bg-card p-2 shadow-dropdown animate-fade-in-down"
              >
                <div class="flex items-center justify-between border-b border-border px-2.5 pb-2 pt-1">
                  <span class="text-xs font-semibold text-foreground">
                    {{ locale === 'id' ? 'Notifikasi Sistem' : 'System Notifications' }}
                  </span>
                  <span class="rounded-md bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                    {{ totalAlertCount }} {{ locale === 'id' ? 'Aktif' : 'Active' }}
                  </span>
                </div>

                <div class="divide-y divide-border/60 py-1">
                  <router-link
                    to="/dashboard/sales"
                    class="flex items-start gap-2.5 rounded-lg px-2.5 py-2.5 transition-colors hover:bg-muted"
                    @click="notifOpen = false"
                  >
                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/12 text-amber-600 dark:text-amber-400">
                      <ShoppingCartIcon class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                      <p class="text-xs font-semibold text-foreground">
                        {{ alertStats.pendingSales }} {{ locale === 'id' ? 'Penjualan Pending' : 'Pending Sales' }}
                      </p>
                      <p class="text-[11px] text-muted-foreground">
                        {{ locale === 'id' ? 'Menunggu penyelesaian pembayaran / pengiriman' : 'Awaiting completion or dispatch' }}
                      </p>
                    </div>
                  </router-link>

                  <router-link
                    to="/dashboard/stock"
                    class="flex items-start gap-2.5 rounded-lg px-2.5 py-2.5 transition-colors hover:bg-muted"
                    @click="notifOpen = false"
                  >
                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-red-500/12 text-red-600 dark:text-red-400">
                      <ArchiveBoxIcon class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                      <p class="text-xs font-semibold text-foreground">
                        {{ alertStats.lowStockItems }} {{ locale === 'id' ? 'Item Stok Menipis' : 'Low Stock Items' }}
                      </p>
                      <p class="text-[11px] text-muted-foreground">
                        {{ locale === 'id' ? 'Berada di bawah batas minimum gudang' : 'At or below warehouse minimum stock' }}
                      </p>
                    </div>
                  </router-link>

                  <router-link
                    to="/dashboard/kanban"
                    class="flex items-start gap-2.5 rounded-lg px-2.5 py-2.5 transition-colors hover:bg-muted"
                    @click="notifOpen = false"
                  >
                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-primary/12 text-primary">
                      <ViewColumnsIcon class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                      <p class="text-xs font-semibold text-foreground">
                        {{ locale === 'id' ? 'Papan Kanban & Jadwal Proyek' : 'Project Kanban & Schedule' }}
                      </p>
                      <p class="text-[11px] text-muted-foreground">
                        {{ locale === 'id' ? 'Pantau progres tugas proyek aktif' : 'Track active project tasks and deadlines' }}
                      </p>
                    </div>
                  </router-link>
                </div>
              </div>
            </div>

            <!-- DropX User Menu -->
            <div ref="userRootRef" class="relative ml-0.5">
              <button
                type="button"
                aria-haspopup="menu"
                :aria-expanded="userMenuOpen"
                aria-label="Open user menu"
                class="flex h-9 items-center gap-2 rounded-xl border border-border/80 bg-background px-1.5 shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 sm:px-2.5"
                @click="userMenuOpen = !userMenuOpen"
              >
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-linear-to-br from-primary to-teal-500 text-[11px] font-bold text-white">
                  {{ userInitials }}
                </span>
                <span class="hidden text-left md:block max-w-32.5">
                  <span class="block truncate text-xs font-semibold leading-none text-foreground">
                    {{ authStore.user?.name || 'Admin' }}
                  </span>
                  <span class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground truncate">
                    <ShieldCheckIcon class="h-3 w-3 shrink-0 text-emerald-500" />
                    <span class="capitalize truncate">{{ $label(authStore.user?.role) }}</span>
                  </span>
                </span>
                <ChevronDownIcon
                  :class="[
                    'hidden h-3.5 w-3.5 text-muted-foreground transition-transform duration-150 sm:block',
                    userMenuOpen ? 'rotate-180' : ''
                  ]"
                />
              </button>

              <!-- User Dropdown -->
              <div
                v-if="userMenuOpen"
                role="menu"
                class="absolute right-0 top-full z-50 mt-2 w-60 rounded-xl border border-border bg-card p-1.5 shadow-dropdown animate-fade-in-down"
              >
                <div class="border-b border-border px-2.5 pb-2.5 pt-1.5">
                  <p class="truncate text-sm font-semibold text-foreground">{{ authStore.user?.name }}</p>
                  <p class="truncate text-xs text-muted-foreground">{{ authStore.user?.email }}</p>
                </div>

                <!-- Theme Quick Selector -->
                <div class="border-b border-border px-2.5 py-2">
                  <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                    {{ locale === 'id' ? 'Tema Tampilan' : 'Appearance' }}
                  </p>
                  <div class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1">
                    <button
                      v-for="opt in themeOptions"
                      :key="opt.value"
                      type="button"
                      :class="[
                        'rounded-md px-2 py-1 text-[11px] font-medium transition-colors',
                        themeStore.mode === opt.value
                          ? 'bg-card text-foreground shadow-xs font-semibold'
                          : 'text-muted-foreground hover:text-foreground'
                      ]"
                      @click="themeStore.setMode(opt.value)"
                    >
                      {{ opt.label }}
                    </button>
                  </div>
                </div>

                <div class="py-1">
                  <router-link
                    to="/dashboard"
                    role="menuitem"
                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                    @click="userMenuOpen = false"
                  >
                    <Squares2X2Icon class="h-4 w-4 text-muted-foreground" />
                    {{ $t('nav.dashboard') }}
                  </router-link>

                  <router-link
                    to="/dashboard/calendar"
                    role="menuitem"
                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                    @click="userMenuOpen = false"
                  >
                    <CalendarDaysIcon class="h-4 w-4 text-muted-foreground" />
                    {{ locale === 'id' ? 'Kalender Jadwal' : 'Schedule Calendar' }}
                  </router-link>

                  <router-link
                    v-if="authStore.isAdmin"
                    to="/dashboard/cms/settings"
                    role="menuitem"
                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                    @click="userMenuOpen = false"
                  >
                    <Cog6ToothIcon class="h-4 w-4 text-muted-foreground" />
                    {{ $t('nav.siteSettings') }}
                  </router-link>

                  <router-link
                    v-if="authStore.isSuperAdmin"
                    to="/dashboard/users"
                    role="menuitem"
                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                    @click="userMenuOpen = false"
                  >
                    <UsersIcon class="h-4 w-4 text-muted-foreground" />
                    {{ $t('nav.userManagement') }}
                  </router-link>
                </div>

                <div class="border-t border-border pt-1">
                  <button
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-destructive transition-colors hover:bg-destructive/10"
                    @click="handleLogout"
                  >
                    <ArrowRightOnRectangleIcon class="h-4 w-4" />
                    {{ $t('common.logout') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </header>

      <!-- Scrollable Page Content -->
      <main class="dashboard-main flex-1 min-h-0 min-w-0 overflow-y-auto overflow-x-hidden p-4 lg:p-6">
        <div class="flex min-h-full flex-col justify-between">
          <div class="w-full max-w-full min-w-0 space-y-4 animate-fade-in">
            <!-- Auto Breadcrumb bar for standard ERP subpages -->
            <div v-if="showAutoBreadcrumb" class="flex flex-wrap items-center justify-between gap-2 pb-1">
              <Breadcrumb />
            </div>

            <router-view />
          </div>

          <AdminFooter />
        </div>
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  Bars3Icon,
  ChevronDoubleLeftIcon,
  ChevronDoubleRightIcon,
  MagnifyingGlassIcon,
  ArrowsPointingOutIcon,
  ArrowsPointingInIcon,
  SunIcon,
  MoonIcon,
  BellIcon,
  ChevronDownIcon,
  ShieldCheckIcon,
  Squares2X2Icon,
  CalendarDaysIcon,
  Cog6ToothIcon,
  UsersIcon,
  ArrowRightOnRectangleIcon,
  ShoppingCartIcon,
  ArchiveBoxIcon,
  ViewColumnsIcon,
  PlusCircleIcon,
} from '@heroicons/vue/24/outline'

import { useAuthStore } from '../stores/auth'
import { useThemeStore } from '../stores/theme'
import api from '../services/api'
import { buildAdminNavigation, filterNavigationByRole } from '../config/adminNavigation'

import Sidebar from '../components/Sidebar.vue'
import MobileSidebar from '../components/MobileSidebar.vue'
import LanguageSwitcher from '../components/LanguageSwitcher.vue'
import Breadcrumb from '../components/ui/Breadcrumb.vue'
import AdminFooter from '../components/ui/AdminFooter.vue'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const themeStore = useThemeStore()
const { t, locale } = useI18n()

const sidebarCollapsed = ref(false)
const mobileOpen = ref(false)
const isFullscreen = ref(false)

// Search (Ctrl + K)
const searchOpen = ref(false)
const searchQuery = ref('')
const searchCursor = ref(0)
const searchRootRef = ref(null)
const searchInputRef = ref(null)

// Notifications & User Menu
const notifOpen = ref(false)
const notifRootRef = ref(null)
const userMenuOpen = ref(false)
const userRootRef = ref(null)
const alertStats = ref({ pendingSales: 0, lowStockItems: 0 })

const pagesWithOwnHeader = new Set(['Dashboard', 'Calendar', 'Kanban'])
const showAutoBreadcrumb = computed(() => {
  return route.path !== '/dashboard' && !pagesWithOwnHeader.has(String(route.name || ''))
})

const themeOptions = computed(() => [
  { value: 'light', label: locale.value === 'id' ? 'Terang' : 'Light' },
  { value: 'dark', label: locale.value === 'id' ? 'Gelap' : 'Dark' },
  { value: 'system', label: 'Auto' },
])

const userInitials = computed(() => {
  const name = (authStore.user?.name || 'Admin').trim()
  const parts = name.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) {
    return (parts[0][0] + parts[1][0]).toUpperCase()
  }
  return name.slice(0, 2).toUpperCase()
})

const totalAlertCount = computed(() => {
  return Number(alertStats.value.pendingSales || 0) + Number(alertStats.value.lowStockItems || 0)
})

const searchableEntries = computed(() => {
  const sections = filterNavigationByRole(buildAdminNavigation(t), {
    isSuperAdmin: authStore.isSuperAdmin,
    userRole: authStore.user?.role || 'admin',
  })

  const navEntries = sections.flatMap((sec) =>
    sec.items.map((item) => ({
      name: item.name,
      to: item.to,
      group: sec.label,
      icon: item.icon,
      keywords: item.keywords || '',
    }))
  )

  const quickActions = [
    {
      name: locale.value === 'id' ? '+ Buat Transaksi Penjualan Baru' : '+ Create New Sale',
      to: '/dashboard/sales/create',
      group: locale.value === 'id' ? 'Aksi Cepat' : 'Quick Actions',
      icon: PlusCircleIcon,
      keywords: 'tambah buat sale invoice penjualan baru',
    },
    {
      name: locale.value === 'id' ? '+ Buat Proyek Baru' : '+ Create New Project',
      to: '/dashboard/projects/new',
      group: locale.value === 'id' ? 'Aksi Cepat' : 'Quick Actions',
      icon: PlusCircleIcon,
      keywords: 'tambah buat project proyek investasi instalasi baru',
    },
    {
      name: locale.value === 'id' ? '+ Buat Pembelian Baru' : '+ Create New Purchase',
      to: '/dashboard/purchases/create',
      group: locale.value === 'id' ? 'Aksi Cepat' : 'Quick Actions',
      icon: PlusCircleIcon,
      keywords: 'tambah buat purchase po pembelian baru',
    },
  ]

  return [...navEntries, ...quickActions]
})

const filteredSearchItems = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return searchableEntries.value.slice(0, 10)
  return searchableEntries.value.filter((item) => {
    const hay = `${item.name} ${item.group} ${item.to} ${item.keywords}`.toLowerCase()
    return hay.includes(q)
  })
})

watch(searchQuery, () => {
  searchCursor.value = 0
})

const openSearch = async () => {
  searchOpen.value = true
  notifOpen.value = false
  userMenuOpen.value = false
  await nextTick()
  searchInputRef.value?.focus()
}

const closeSearch = () => {
  searchOpen.value = false
  searchQuery.value = ''
}

const moveSearchCursor = (delta) => {
  const len = filteredSearchItems.value.length
  if (!len) return
  searchCursor.value = (searchCursor.value + delta + len) % len
}

const selectHighlightedSearch = () => {
  const item = filteredSearchItems.value[searchCursor.value]
  if (item) {
    navigateFromSearch(item)
  }
}

const navigateFromSearch = (item) => {
  closeSearch()
  router.push(item.to)
}

const toggleNotifications = () => {
  notifOpen.value = !notifOpen.value
  userMenuOpen.value = false
  if (notifOpen.value) {
    fetchAlertStats()
  }
}

const fetchAlertStats = async () => {
  try {
    const res = await api.get('/dashboard/stats')
    if (res?.data) {
      alertStats.value = {
        pendingSales: Number(res.data.pendingSales || 0),
        lowStockItems: Number(res.data.lowStockItems || 0),
      }
    }
  } catch {
    // Non-blocking header indicator
  }
}

const toggleFullscreen = async () => {
  try {
    if (!document.fullscreenElement) {
      await document.documentElement.requestFullscreen()
    } else {
      await document.exitFullscreen()
    }
  } catch {
    // Ignore browser fullscreen restriction if any
  }
}

const onFullscreenChange = () => {
  isFullscreen.value = Boolean(document.fullscreenElement)
}

const onGlobalKeydown = (e) => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault()
    openSearch()
  } else if (e.key === 'Escape') {
    notifOpen.value = false
    userMenuOpen.value = false
  }
}

const onGlobalPointerDown = (e) => {
  if (searchOpen.value && searchRootRef.value && !searchRootRef.value.contains(e.target)) {
    closeSearch()
  }
  if (notifOpen.value && notifRootRef.value && !notifRootRef.value.contains(e.target)) {
    notifOpen.value = false
  }
  if (userMenuOpen.value && userRootRef.value && !userRootRef.value.contains(e.target)) {
    userMenuOpen.value = false
  }
}

const handleResize = () => {
  if (window.innerWidth >= 1024 && mobileOpen.value) {
    mobileOpen.value = false
  }
}

onMounted(() => {
  themeStore.init()
  const saved = localStorage.getItem('sidebar-collapsed')
  if (saved !== null) {
    sidebarCollapsed.value = JSON.parse(saved)
  } else if (window.innerWidth < 1280) {
    sidebarCollapsed.value = true
  }
  fetchAlertStats()
  window.addEventListener('resize', handleResize)
  window.addEventListener('keydown', onGlobalKeydown)
  document.addEventListener('pointerdown', onGlobalPointerDown)
  document.addEventListener('fullscreenchange', onFullscreenChange)
})

onUnmounted(() => {
  window.removeEventListener('resize', handleResize)
  window.removeEventListener('keydown', onGlobalKeydown)
  document.removeEventListener('pointerdown', onGlobalPointerDown)
  document.removeEventListener('fullscreenchange', onFullscreenChange)
})

watch(() => route.fullPath, () => {
  mobileOpen.value = false
  notifOpen.value = false
  userMenuOpen.value = false
  closeSearch()
})

const toggleSidebar = () => {
  sidebarCollapsed.value = !sidebarCollapsed.value
  localStorage.setItem('sidebar-collapsed', JSON.stringify(sidebarCollapsed.value))
}

const pageTitle = computed(() => {
  const routeName = route.name
  if (routeName && t(`pageTitles.${String(routeName)}`) !== `pageTitles.${String(routeName)}`) {
    return t(`pageTitles.${String(routeName)}`)
  }
  return t('pageTitles.Dashboard')
})

const handleLogout = async () => {
  userMenuOpen.value = false
  await authStore.logout()
  router.push('/login')
}
</script>
