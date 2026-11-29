import { defineStore } from 'pinia'

const STORAGE_KEY = 'mdi-dropx-theme'

export const useThemeStore = defineStore('theme', {
  state: () => ({
    mode: typeof window !== 'undefined' ? (localStorage.getItem(STORAGE_KEY) || 'light') : 'light',
    systemDark:
      typeof window !== 'undefined' && window.matchMedia
        ? window.matchMedia('(prefers-color-scheme: dark)').matches
        : false,
    initialized: false,
    isPublicRoute: false,
  }),

  getters: {
    resolvedTheme: (state) => {
      if (state.mode === 'system') {
        return state.systemDark ? 'dark' : 'light'
      }
      return state.mode === 'dark' ? 'dark' : 'light'
    },
    isDark() {
      return this.resolvedTheme === 'dark'
    },
  },

  actions: {
    init() {
      if (this.initialized || typeof window === 'undefined') return
      this.initialized = true

      const saved = localStorage.getItem(STORAGE_KEY)
      if (saved === 'light' || saved === 'dark' || saved === 'system') {
        this.mode = saved
      }

      if (window.matchMedia) {
        const mq = window.matchMedia('(prefers-color-scheme: dark)')
        this.systemDark = mq.matches
        const handler = (e) => {
          this.systemDark = e.matches
          this.applyDocumentClass()
        }
        if (mq.addEventListener) {
          mq.addEventListener('change', handler)
        }
      }

      this.applyDocumentClass()
    },

    setPublicRoute(isPublic) {
      this.isPublicRoute = Boolean(isPublic)
      this.applyDocumentClass()
    },

    setMode(mode) {
      if (!['light', 'dark', 'system'].includes(mode)) return
      this.mode = mode
      if (typeof window !== 'undefined') {
        localStorage.setItem(STORAGE_KEY, mode)
      }
      this.applyDocumentClass()
    },

    toggleTheme() {
      this.setMode(this.resolvedTheme === 'dark' ? 'light' : 'dark')
    },

    applyDocumentClass() {
      if (typeof document === 'undefined') return
      const html = document.documentElement
      if (this.isPublicRoute) {
        html.classList.remove('dark')
        html.style.colorScheme = 'light'
        return
      }
      if (this.resolvedTheme === 'dark') {
        html.classList.add('dark')
        html.style.colorScheme = 'dark'
      } else {
        html.classList.remove('dark')
        html.style.colorScheme = 'light'
      }
    },
  },
})
