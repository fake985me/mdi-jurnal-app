<template>
  <div class="h-dvh w-full max-w-full overflow-hidden flex bg-linear-to-br from-gray-50 to-gray-100">
    <!-- Desktop & Laptop Sidebar -->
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
    <div class="flex-1 min-w-0 h-dvh flex flex-col overflow-hidden">
      <!-- Top Bar -->
      <header class="shrink-0 z-30 bg-white/95 backdrop-blur shadow-xs h-14 sm:h-16 flex items-center justify-between gap-2 px-3 sm:px-5 lg:px-6 border-b border-gray-200">
        <div class="flex items-center gap-2 sm:gap-3 min-w-0">
          <!-- Mobile / Tablet Menu Button -->
          <button
            type="button"
            class="lg:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors shrink-0"
            aria-label="Open navigation menu"
            @click="mobileOpen = true"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>

          <h2 class="text-base sm:text-lg lg:text-2xl font-bold bg-linear-to-r from-indigo-600 to-purple-600 bg-clip-text text-transparent truncate">
            {{ pageTitle }}
          </h2>
        </div>

        <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
          <!-- Language Switcher -->
          <LanguageSwitcher />

          <div class="flex items-center gap-2 sm:gap-2.5 px-2 sm:px-3 py-1.5 bg-gray-50 rounded-lg border border-gray-100">
            <div
              class="w-7 h-7 sm:w-8 sm:h-8 bg-linear-to-r from-indigo-500 to-purple-500 rounded-full flex items-center justify-center text-white font-bold text-xs sm:text-sm shrink-0">
              {{ authStore.user?.name?.charAt(0).toUpperCase() }}
            </div>
            <div class="hidden md:block text-sm leading-tight max-w-[140px]">
              <p class="font-semibold text-gray-800 truncate">{{ authStore.user?.name }}</p>
              <p class="text-xs text-gray-500 capitalize truncate">{{ $label(authStore.user?.role) }}</p>
            </div>
          </div>

          <button
            @click="handleLogout"
            :title="$t('common.logout')"
            class="px-2.5 sm:px-4 py-2 bg-linear-to-r from-red-600 to-red-700 text-white rounded-lg hover:from-red-700 hover:to-red-800 transition-all duration-200 shadow-sm hover:shadow text-xs sm:text-sm font-medium flex items-center gap-1.5 shrink-0"
          >
            <svg class="w-4 h-4 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a2 2 0 01-2 2H6a2 2 0 01-2-2V7a2 2 0 012-2h5a2 2 0 012 2v1" />
            </svg>
            <span class="hidden sm:inline">{{ $t('common.logout') }}</span>
          </button>
        </div>
      </header>

      <!-- Scrollable Page Content inside 1-Screen Viewport Shell -->
      <main class="dashboard-main flex-1 min-h-0 min-w-0 overflow-y-auto overflow-x-hidden p-3 sm:p-4 lg:p-5">
        <div class="w-full max-w-full min-w-0 animate-fade-in">
          <router-view />
        </div>
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '../stores/auth'

import Sidebar from '../components/Sidebar.vue'
import MobileSidebar from '../components/MobileSidebar.vue'
import LanguageSwitcher from '../components/LanguageSwitcher.vue'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { t } = useI18n()

// Sidebar states
const sidebarCollapsed = ref(false)
const mobileOpen = ref(false)

const handleResize = () => {
  if (window.innerWidth >= 1024 && mobileOpen.value) {
    mobileOpen.value = false
  }
}

onMounted(() => {
  const saved = localStorage.getItem('sidebar-collapsed')
  if (saved !== null) {
    sidebarCollapsed.value = JSON.parse(saved)
  } else if (window.innerWidth < 1280) {
    sidebarCollapsed.value = true
  }
  window.addEventListener('resize', handleResize)
})

onUnmounted(() => {
  window.removeEventListener('resize', handleResize)
})

watch(() => route.fullPath, () => {
  mobileOpen.value = false
})

const toggleSidebar = () => {
  sidebarCollapsed.value = !sidebarCollapsed.value
  localStorage.setItem(
    'sidebar-collapsed',
    JSON.stringify(sidebarCollapsed.value)
  )
}

const pageTitle = computed(() => {
  const routeName = route.name
  if (routeName && t(`pageTitles.${routeName}`) !== `pageTitles.${routeName}`) {
    return t(`pageTitles.${routeName}`)
  }
  return t('pageTitles.Dashboard')
})

const handleLogout = async () => {
  await authStore.logout()
  router.push('/login')
}
</script>
