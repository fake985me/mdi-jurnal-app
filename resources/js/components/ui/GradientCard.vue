<template>
  <component
    :is="to ? 'router-link' : 'div'"
    :to="to || undefined"
    :class="[
      `gradient-${variant} relative block overflow-hidden rounded-xl p-5 text-white shadow-card transition-transform duration-200 animate-fade-in-up`,
      to ? 'hover:-translate-y-0.5 hover:shadow-dropdown cursor-pointer' : ''
    ]"
  >
    <div class="pointer-events-none absolute -right-3 -top-3 h-20 w-20 rounded-full bg-white/10" />
    <div class="pointer-events-none absolute -bottom-4 -right-4 h-24 w-24 rounded-full bg-white/5" />

    <div class="relative">
      <div class="flex items-center justify-between gap-2">
        <p class="text-xs font-medium text-white/85 truncate">{{ title }}</p>
        <div
          v-if="$slots.icon"
          class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/15"
        >
          <slot name="icon" />
        </div>
      </div>

      <p class="mt-2 text-2xl font-bold tracking-tight truncate">{{ value }}</p>

      <p v-if="subtitle || change !== null" class="mt-1.5 text-xs text-white/75 truncate">
        <span v-if="change !== null" class="font-semibold text-white mr-1">
          {{ Number(change) >= 0 ? '↑' : '↓' }} {{ Math.abs(Number(change)) }}%
        </span>
        <span>{{ subtitle }}</span>
      </p>
    </div>
  </component>
</template>

<script setup>
defineProps({
  title: {
    type: String,
    required: true,
  },
  value: {
    type: [String, Number],
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  change: {
    type: [Number, String],
    default: null,
  },
  variant: {
    type: String,
    default: 'primary',
  },
  to: {
    type: String,
    default: '',
  },
})
</script>
