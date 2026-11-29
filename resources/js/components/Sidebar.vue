<template>
  <aside
    :class="[
      'flex flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground transition-all duration-200 select-none',
      mobile
        ? 'h-dvh w-[264px] max-w-[85vw] shadow-modal'
        : collapsed
          ? 'h-dvh w-[64px]'
          : 'h-dvh w-[252px]'
    ]"
  >
    <!-- Brand Header (68px height matching DropX Admin) -->
    <div
      :class="[
        'flex h-[68px] shrink-0 items-center border-b border-sidebar-border',
        collapsed && !mobile ? 'justify-center px-2' : 'justify-between px-4'
      ]"
    >
      <router-link
        to="/dashboard"
        aria-label="MDI Jurnal Dashboard"
        :class="collapsed && !mobile ? 'mx-auto' : 'min-w-0'"
        @click="mobile && $emit('close')"
      >
        <MdiBrand :show-wordmark="!collapsed || mobile" />
      </router-link>

      <button
        v-if="mobile"
        type="button"
        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-foreground lg:hidden"
        aria-label="Close sidebar"
        @click="$emit('close')"
      >
        <XMarkIcon class="h-4 w-4" />
      </button>
    </div>

    <!-- Navigation Groups -->
    <nav class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4" aria-label="Main navigation">
      <div class="space-y-5">
        <div v-for="group in filteredMenuSections" :key="group.label">
          <p
            v-if="!collapsed || mobile"
            class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-widest text-muted-foreground"
          >
            {{ group.label }}
          </p>

          <div class="space-y-0.5">
            <router-link
              v-for="item in group.items"
              :key="item.to"
              :to="item.to"
              :title="collapsed && !mobile ? item.name : undefined"
              :aria-label="collapsed && !mobile ? item.name : undefined"
              :aria-current="isRouteActive(item) ? 'page' : undefined"
              :class="[
                'group flex w-full items-center gap-3 rounded-lg px-3 py-[7px] text-[13px] font-medium transition-colors duration-150',
                isRouteActive(item)
                  ? 'bg-primary/10 text-primary font-semibold dark:bg-primary/18'
                  : 'text-sidebar-foreground hover:bg-sidebar-accent hover:text-foreground',
                collapsed && !mobile ? 'justify-center px-2' : ''
              ]"
              @click="$emit('close')"
            >
              <component
                :is="item.icon"
                :class="[
                  'h-[17px] w-[17px] shrink-0 transition-colors',
                  isRouteActive(item) ? 'text-primary' : 'text-muted-foreground group-hover:text-foreground'
                ]"
              />
              <template v-if="!collapsed || mobile">
                <span class="flex-1 truncate">{{ item.name }}</span>
                <span
                  v-if="item.badge"
                  class="rounded-md bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary"
                >
                  {{ item.badge }}
                </span>
              </template>
            </router-link>
          </div>
        </div>
      </div>
    </nav>

    <!-- Bottom Compact Info Card (only when expanded) -->
    <div
      v-if="!collapsed || mobile"
      class="shrink-0 border-t border-sidebar-border p-3"
    >
      <div class="flex items-center justify-between rounded-lg bg-muted/70 px-3 py-2 text-xs">
        <div class="min-w-0">
          <p class="font-semibold text-foreground truncate">MDI Jurnal v2.0</p>
          <p class="text-[11px] text-muted-foreground truncate">Ctrl + K {{ $t('common.search') || 'Cari Cepat' }}</p>
        </div>
        <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500" title="System Online" />
      </div>
    </div>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import MdiBrand from './ui/MdiBrand.vue'
import { buildAdminNavigation, filterNavigationByRole } from '../config/adminNavigation'

const props = defineProps({
  collapsed: Boolean,
  mobile: {
    type: Boolean,
    default: false,
  },
  isSuperAdmin: Boolean,
  userRole: {
    type: String,
    default: 'admin',
  },
})

defineEmits(['toggle', 'close'])

const route = useRoute()
const { t } = useI18n()

const filteredMenuSections = computed(() => {
  const all = buildAdminNavigation(t)
  return filterNavigationByRole(all, {
    isSuperAdmin: props.isSuperAdmin,
    userRole: props.userRole,
  })
})

const isRouteActive = (item) => {
  if (item.exact) {
    return route.path === item.to
  }
  if (item.to === '/dashboard/projects') {
    return (
      route.path === '/dashboard/projects' ||
      route.path.startsWith('/dashboard/projects/') ||
      route.path === '/dashboard/project-investments' ||
      route.path.startsWith('/dashboard/project-investments/')
    )
  }
  return route.path === item.to || route.path.startsWith(item.to + '/')
}
</script>
