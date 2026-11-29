<template>
  <div ref="rootRef" class="relative">
    <button
      type="button"
      @click="isOpen = !isOpen"
      :aria-expanded="isOpen"
      aria-label="Switch language"
      class="flex h-9 items-center gap-1.5 rounded-lg border border-border/80 bg-background px-2.5 text-xs font-semibold text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-foreground"
    >
      <span class="text-sm leading-none">{{ currentFlag }}</span>
      <span class="uppercase">{{ locale }}</span>
      <ChevronDownIcon
        :class="['h-3.5 w-3.5 transition-transform duration-150', isOpen ? 'rotate-180' : '']"
      />
    </button>

    <div
      v-if="isOpen"
      class="absolute right-0 top-full z-50 mt-2 w-40 rounded-xl border border-border bg-card p-1.5 shadow-dropdown animate-fade-in-down"
    >
      <button
        v-for="lang in languages"
        :key="lang.code"
        type="button"
        @click="switchLanguage(lang.code)"
        :class="[
          'flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-medium transition-colors',
          locale === lang.code
            ? 'bg-primary/10 text-primary font-semibold'
            : 'text-foreground hover:bg-muted'
        ]"
      >
        <span class="text-base leading-none">{{ lang.flag }}</span>
        <span class="flex-1">{{ lang.label }}</span>
        <CheckIcon v-if="locale === lang.code" class="h-3.5 w-3.5 text-primary" />
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { ChevronDownIcon, CheckIcon } from '@heroicons/vue/24/outline'

const { locale } = useI18n()
const isOpen = ref(false)
const rootRef = ref(null)

const languages = [
  { code: 'id', label: 'Indonesia', flag: '🇮🇩' },
  { code: 'en', label: 'English', flag: '🇺🇸' },
]

const currentFlag = computed(() => {
  const lang = languages.find((l) => l.code === locale.value)
  return lang?.flag || '🌐'
})

const switchLanguage = (code) => {
  locale.value = code
  localStorage.setItem('locale', code)
  isOpen.value = false
}

const closeDropdown = (e) => {
  if (rootRef.value && !rootRef.value.contains(e.target)) {
    isOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('pointerdown', closeDropdown)
})

onUnmounted(() => {
  document.removeEventListener('pointerdown', closeDropdown)
})
</script>
