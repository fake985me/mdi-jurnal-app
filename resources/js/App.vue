<template>
  <div :class="isPublic ? 'min-h-dvh flex flex-col pb-14 md:pb-0 max-w-full overflow-x-clip bg-white text-gray-900' : 'max-w-full overflow-x-clip'">
    <navbar v-if="isPublic" />
    <div :class="isPublic ? 'flex-1 min-w-0' : ''">
      <router-view />
    </div>
    <customer-view v-if="isPublic" />
    <AppFooter v-if="isPublic" />
  </div>
</template>

<script setup>
import { RouterView, useRoute } from 'vue-router'
import { computed, onMounted, watch } from 'vue'

import Navbar from './components/Navbar.vue'
import CustomerView from './views/partial/CustomerView.vue'
import AppFooter from './components/Footer.vue'
import { useThemeStore } from './stores/theme'
import '../css/app.css'

const route = useRoute()
const themeStore = useThemeStore()

const isPublic = computed(() => route.meta.public === true)

onMounted(() => {
  themeStore.init()
  themeStore.setPublicRoute(isPublic.value)
})

watch(isPublic, (val) => {
  themeStore.setPublicRoute(val)
}, { immediate: true })
</script>
