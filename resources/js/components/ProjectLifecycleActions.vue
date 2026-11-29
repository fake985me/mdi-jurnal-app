<template>
  <div class="flex flex-wrap gap-2">
    <template v-if="canManage">
      <button v-if="project.status === 'pending'" @click="transition('approve')" :disabled="busy" class="btn-primary">{{ $t('projectInvestment.actions.approve') }}</button>
      <button v-if="project.status === 'approved'" @click="transition('start')" :disabled="busy" class="btn-primary">{{ $t('projectInvestment.actions.start') }}</button>
      <button v-if="['approved', 'active'].includes(project.status)" @click="transition('complete')" :disabled="busy" class="btn-primary">{{ $t('projectInvestment.actions.complete') }}</button>
      <button v-if="!['completed', 'cancelled'].includes(project.status)" @click="transition('cancel')" :disabled="busy" class="btn-secondary text-red-600">{{ $t('projectInvestment.actions.cancel') }}</button>
    </template>
    <a :href="`/api/project-investments/${project.id}/export`" target="_blank" rel="noopener" class="btn-secondary">{{ $t('projectInvestment.actions.export') }}</a>
    <p v-if="error" role="alert" class="w-full text-sm text-red-700">{{ error }}</p>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '../stores/auth';
import api from '../services/api';

const props = defineProps({ project: { type: Object, required: true } });
const emit = defineEmits(['refresh']);
const { t } = useI18n();
const auth = useAuthStore();
const canManage = computed(() => ['superadmin', 'admin', 'sales', 'staff'].includes(auth.user?.role));
const busy = ref(false);
const error = ref('');
const transition = async (action) => {
  if (!window.confirm(t(`projectsPage.confirm.${action}`))) return;
  busy.value = true;
  error.value = '';
  try {
    await api.post(`/project-investments/${props.project.id}/${action}`);
    emit('refresh');
  } catch (failure) {
    error.value = failure.response?.data?.message || t('projectsPage.actionError');
  } finally {
    busy.value = false;
  }
};
</script>
