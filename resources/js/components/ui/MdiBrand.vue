<template>
  <div class="inline-flex items-center gap-2.5 select-none">
    <!-- Preserved MDI Brand Mark in sleek DropX rounded container -->
    <div
      :class="[
        'flex items-center justify-center rounded-xl border border-primary/20 bg-primary/8 dark:bg-primary/15 shrink-0 transition-transform duration-150',
        size === 'lg' ? 'h-12 w-12' : 'h-9 w-9'
      ]"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        fill="none"
        aria-hidden="true"
        :class="size === 'lg' ? 'h-8 w-8' : 'h-6 w-6'"
        viewBox="0 0.25 2.05 1.55"
      >
        <path
          class="fill-primary dark:fill-indigo-400"
          d="M.892 1.548H.678v-.296q0-.034-.008-.047t-.027-.013q-.036 0-.036.061v.296H.394v-.296q0-.034-.008-.047t-.027-.014q-.036 0-.036.061v.296H.11V1.21q0-.092.064-.157T.331.988q.095 0 .17.077Q.585.988.669.988q.107 0 .172.075.051.058.051.17zM1.374.8h.214v.458q0 .126-.069.205-.04.046-.1.073t-.125.027q-.128 0-.215-.083t-.088-.202q0-.116.087-.201t.206-.085l.057.003v.227q-.026-.02-.053-.02-.033 0-.057.023t-.024.056q0 .032.024.055t.059.023q.082 0 .082-.11zm.578.199v.549h-.214V.999zM1.926.786q-.032-.03-.075-.03t-.075.03-.032.07q0 .014.003.026l.006.016q.007.016.021.028.03.028.077.028c.047 0 .057-.009.077-.028q.014-.013.021-.029l.002-.005q.006-.017.006-.037 0-.04-.032-.07m.065.016Q1.973.754 1.928.729T1.834.717q-.046.011-.068.048L1.763.77l-.001.002q.02-.036.066-.045.048-.01.092.014t.064.069q.017.042.001.077.021-.04.004-.087m.043-.02Q2.011.722 1.955.692c-.056-.03-.076-.025-.116-.015q-.056.014-.083.058l-.004.006-.001.002Q1.775.7 1.832.689q.058-.012.114.018t.078.085q.021.051.002.094.025-.049.004-.106"
        />
      </svg>
    </div>

    <div v-if="showWordmark" class="min-w-0 leading-tight text-left">
      <div class="flex items-center gap-1.5">
        <span :class="['font-bold tracking-tight text-foreground truncate', size === 'lg' ? 'text-lg' : 'text-[15px]']">
          MDI Jurnal
        </span>
        <span class="rounded-md bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-primary">
          ERP
        </span>
      </div>
      <p v-if="subtitle" class="text-[11px] text-muted-foreground truncate">
        {{ subtitle }}
      </p>
    </div>
  </div>
</template>

<script setup>
defineProps({
  showWordmark: {
    type: Boolean,
    default: true,
  },
  subtitle: {
    type: String,
    default: 'Enterprise Console',
  },
  size: {
    type: String,
    default: 'md',
  },
})
</script>
