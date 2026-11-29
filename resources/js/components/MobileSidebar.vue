<script setup>
import Sidebar from './Sidebar.vue'

defineProps({
  isSuperAdmin: Boolean,
  userRole: {
    type: String,
    default: 'admin',
  },
})

defineEmits(['close'])
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex lg:hidden bg-black/45 backdrop-blur-[1px] animate-fade-in"
    @click.self="$emit('close')"
  >
    <div class="animate-slide-in-left">
      <Sidebar
        :mobile="true"
        :collapsed="false"
        :is-super-admin="isSuperAdmin"
        :user-role="userRole"
        @close="$emit('close')"
      />
    </div>
  </div>
</template>
