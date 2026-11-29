<template>
  <div class="space-y-5">
    <div>
      <p class="mt-1 text-sm text-gray-600">{{ $t('ui.manageProductReturnsAndWarrantyClaims') }}</p>
    </div>
    <div role="tablist" :aria-label="$t('rmaTabs.navigation')" class="flex gap-2 border-b border-gray-200" @keydown="moveTab">
      <button v-for="tab in tabs" :id="`rma-tab-${tab}`" :key="tab" type="button" role="tab"
        :aria-selected="activeTab === tab" aria-controls="rma-management-panel" :tabindex="activeTab === tab ? 0 : -1"
        @click="selectTab(tab)" class="border-b-2 px-5 py-3 text-sm font-semibold transition-colors"
        :class="activeTab === tab ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-900'">
        {{ $t(tab === 'claims' ? 'rmaTabs.claims' : 'pageTitles.RMAShipments') }}
      </button>
    </div>
    <section id="rma-management-panel" role="tabpanel" :aria-labelledby="`rma-tab-${activeTab}`">
      <component :is="activeTab === 'shipments' ? RMAShipments : RMAs" :key="activeTab" embedded />
    </section>
  </div>
</template>

<script setup>
import {computed, nextTick} from 'vue';
import {useRoute, useRouter} from 'vue-router';
import RMAs from './RMAs.vue';
import RMAShipments from './RMAShipments.vue';

const route = useRoute(), router = useRouter();
const tabs = ['claims', 'shipments'];
const activeTab = computed(() => route.query.tab === 'shipments' ? 'shipments' : 'claims');
const selectTab = tab => router.push({name: 'RMAs', query: {...route.query, tab}});
const moveTab = async event => {
  let target;
  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') target = tabs[(tabs.indexOf(activeTab.value) + 1) % tabs.length];
  else if (event.key === 'Home') target = tabs[0];
  else if (event.key === 'End') target = tabs[tabs.length - 1];
  else return;
  event.preventDefault();
  await selectTab(target);
  await nextTick();
  document.getElementById(`rma-tab-${target}`)?.focus();
};
</script>
