<template>
  <footer class="mt-8 flex flex-col gap-2 border-t border-border/80 pt-4 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
    <span>&copy; {{ currentYear }} MDI Jurnal ERP &bull; Enterprise Edition</span>
    <p class="text-xs text-muted-foreground">
      UI designed by
      <a
        href="https://mdi-solutions.com/"
        target="_blank"
        rel="noopener noreferrer"
        class="font-semibold text-primary transition-colors hover:underline"
      >
        Moimstone Dasan Indonesia
      </a>
    </p>
  </footer>
</template>

<script setup>
const currentYear = new Date().getFullYear()
</script>
