<template>
  <div :class="isPublic ? 'min-h-dvh flex flex-col pb-14 md:pb-0 max-w-full overflow-x-clip' : 'max-w-full overflow-x-clip'">
    <navbar v-if="isPublic" />
    <div :class="isPublic ? 'flex-1 min-w-0' : ''">
      <router-view />
    </div>
    <customer-view v-if="isPublic" />
    <AppFooter v-if="isPublic" />
  </div>
</template>

<script setup>
import { RouterView } from 'vue-router'
import { computed } from 'vue';
import { useRoute } from 'vue-router';

import Navbar from './components/Navbar.vue';
import CustomerView from './views/partial/CustomerView.vue';
import AppFooter from './components/Footer.vue';
import '../css/app.css';

const route = useRoute();
const isPublic = computed(() => {
  return route.meta.public === true;
});
</script>
