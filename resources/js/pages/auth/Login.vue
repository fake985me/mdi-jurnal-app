<template>
  <div class="relative flex min-h-dvh w-full flex-col justify-between overflow-hidden bg-background text-foreground">
    <!-- Subtle DropX radial accent -->
    <div class="pointer-events-none absolute inset-0 overflow-hidden">
      <div class="absolute -top-24 left-1/2 h-80 w-[34rem] -translate-x-1/2 rounded-full bg-primary/10 blur-3xl" />
    </div>

    <!-- Top Right Controls: Language + Theme Toggle -->
    <div class="relative z-10 flex items-center justify-between px-4 pt-4 sm:px-6">
      <router-link
        to="/"
        class="inline-flex items-center gap-1.5 rounded-lg border border-border/80 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:text-foreground"
      >
        <ArrowLeftIcon class="h-3.5 w-3.5" />
        <span>{{ $t('common.backToHome') }}</span>
      </router-link>

      <div class="flex items-center gap-2">
        <LanguageSwitcher />
        <button
          type="button"
          class="flex h-9 w-9 items-center justify-center rounded-lg border border-border/80 bg-card text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:text-primary"
          aria-label="Toggle theme"
          @click="themeStore.toggleTheme()"
        >
          <SunIcon v-if="themeStore.isDark" class="h-4 w-4 text-amber-400" />
          <MoonIcon v-else class="h-4 w-4" />
        </button>
      </div>
    </div>

    <!-- Centered DropX Card Login -->
    <div class="relative z-10 flex flex-1 items-center justify-center p-4 sm:p-6">
      <div class="w-full max-w-md rounded-xl border border-border bg-card p-6 sm:p-8 shadow-dropdown animate-fade-in-up">
        <!-- Brand & Heading -->
        <div class="mb-6 flex flex-col items-center text-center">
          <MdiBrand size="lg" subtitle="Enterprise Resource & Journal System" class="mb-4" />
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-foreground">
            {{ $t('login.title') }}
          </h1>
          <p class="mt-1 text-sm text-muted-foreground">
            {{ $t('login.subtitle') }}
          </p>
        </div>

        <!-- Form -->
        <form @submit.prevent="handleLogin" class="space-y-4">
          <div>
            <label for="login-email" class="mb-1.5 block text-xs font-medium text-foreground">
              {{ $t('login.emailLabel') }}
            </label>
            <div class="relative">
              <EnvelopeIcon class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
              <input
                id="login-email"
                v-model="email"
                type="email"
                required
                autocomplete="email"
                class="h-10 w-full rounded-lg border border-input bg-background pl-9 pr-3.5 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus:border-primary focus:outline-none focus:ring-2 focus:ring-ring/20"
                :placeholder="$t('login.emailPlaceholder')"
              />
            </div>
          </div>

          <div>
            <label for="login-password" class="mb-1.5 block text-xs font-medium text-foreground">
              {{ $t('login.passwordLabel') }}
            </label>
            <div class="relative">
              <LockClosedIcon class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
              <input
                id="login-password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                class="h-10 w-full rounded-lg border border-input bg-background pl-9 pr-10 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus:border-primary focus:outline-none focus:ring-2 focus:ring-ring/20"
                :placeholder="$t('login.passwordPlaceholder')"
              />
              <button
                type="button"
                class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md p-1 text-muted-foreground hover:text-foreground"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                @click="showPassword = !showPassword"
              >
                <EyeSlashIcon v-if="showPassword" class="h-4 w-4" />
                <EyeIcon v-else class="h-4 w-4" />
              </button>
            </div>
          </div>

          <!-- Error Banner -->
          <div
            v-if="error"
            class="rounded-lg border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-xs text-destructive"
          >
            {{ $ui(error) }}
            <button
              v-if="pageLoadFailed"
              type="button"
              @click="reloadPage"
              class="mt-1.5 block font-semibold underline"
            >
              {{ $t('authNavigation.reload') }}
            </button>
          </div>

          <button
            type="submit"
            :disabled="loading"
            class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-xs transition-colors hover:bg-primary-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50"
          >
            <span
              v-if="loading"
              class="h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white"
            />
            <span>{{ loading ? $t('login.signingIn') : $t('login.signIn') }}</span>
          </button>
        </form>
      </div>
    </div>

    <!-- Bottom Credit -->
    <div class="relative z-10 px-6 pb-5 text-center text-xs text-muted-foreground">
      &copy; {{ new Date().getFullYear() }} MDI Jurnal ERP &bull; UI inspired by
      <a
        href="https://datadropx.net"
        target="_blank"
        rel="noopener noreferrer"
        class="font-semibold text-primary hover:underline"
      >
        DataDropX
      </a>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import {
  ArrowLeftIcon,
  EnvelopeIcon,
  LockClosedIcon,
  EyeIcon,
  EyeSlashIcon,
  SunIcon,
  MoonIcon,
} from '@heroicons/vue/24/outline'

import { uiText } from '../../utils/uiText'
import { isPageLoadError } from '../../utils/pageLoadError'
import { useAuthStore } from '../../stores/auth'
import { useThemeStore } from '../../stores/theme'
import MdiBrand from '../../components/ui/MdiBrand.vue'
import LanguageSwitcher from '../../components/LanguageSwitcher.vue'

const router = useRouter()
const authStore = useAuthStore()
const themeStore = useThemeStore()

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')
const pageLoadFailed = ref(false)
const reloadPage = () => window.location.reload()

onMounted(() => {
  themeStore.init()
})

const handleLogin = async () => {
  loading.value = true
  error.value = ''
  pageLoadFailed.value = false

  try {
    const response = await authStore.login({
      email: email.value,
      password: password.value,
    })

    if (response.requires_2fa) {
      await router.push('/verify-2fa')
    } else {
      await router.push('/dashboard')
    }
  } catch (err) {
    pageLoadFailed.value = isPageLoadError(err)
    error.value = pageLoadFailed.value
      ? uiText('authNavigation.failed')
      : err.response?.data?.message || uiText('Gagal masuk. Periksa email dan kata sandi Anda.')
  } finally {
    loading.value = false
  }
}
</script>
