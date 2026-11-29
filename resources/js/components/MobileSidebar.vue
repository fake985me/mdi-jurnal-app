<script setup>
import Sidebar from './Sidebar.vue'

defineProps({
  isSuperAdmin: Boolean,
  userRole: {
    type: String,
    default: 'admin'
  }
})

defineEmits(['close'])
</script>

<template>
  <div class="fixed inset-0 z-50 flex lg:hidden bg-black/40 backdrop-blur-[1px]" @click.self="$emit('close')">
    <Sidebar
      :mobile="true"
      :collapsed="false"
      :is-super-admin="isSuperAdmin"
      :user-role="userRole"
      @close="$emit('close')"
    />
  </div>
</template>
