<template>
  <div class="relative flex min-h-dvh w-full flex-col justify-between overflow-hidden bg-background text-foreground">
    <div class="pointer-events-none absolute inset-0 overflow-hidden">
      <div class="absolute -top-24 left-1/2 h-80 w-[34rem] -translate-x-1/2 rounded-full bg-primary/10 blur-3xl" />
    </div>

    <!-- Top Right Controls -->
    <div class="relative z-10 flex items-center justify-between px-4 pt-4 sm:px-6">
      <router-link
        to="/login"
        class="inline-flex items-center gap-1.5 rounded-lg border border-border/80 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground shadow-card transition-colors hover:border-primary/30 hover:text-foreground"
      >
        <ArrowLeftIcon class="h-3.5 w-3.5" />
        <span>{{ $t('ui.kembaliKeLogin') }}</span>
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

    <!-- Centered DropX 2FA Card -->
    <div class="relative z-10 flex flex-1 items-center justify-center p-4 sm:p-6">
      <div class="w-full max-w-md rounded-xl border border-border bg-card p-6 sm:p-8 shadow-dropdown animate-fade-in-up">
        <div class="mb-6 flex flex-col items-center text-center">
          <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-xl border border-primary/20 bg-primary/10 text-primary">
            <ShieldCheckIcon class="h-6 w-6" />
          </div>
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-foreground">
            {{ $t('ui.twoFactorVerification') }}
          </h1>
          <p class="mt-1 text-sm text-muted-foreground">
            {{ $t('ui.enterThe6DigitCodeSentTo') }}
          </p>
          <span class="mt-1.5 inline-flex items-center rounded-md bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-primary break-all">
            {{ maskedEmail }}
          </span>
        </div>

        <form @submit.prevent="handleVerify" class="space-y-5">
          <div>
            <label class="mb-2.5 block text-center text-xs font-medium text-muted-foreground">
              {{ $t('ui.verificationCode') }}
            </label>
            <div class="flex justify-center gap-2">
              <input
                v-for="(digit, index) in codeDigits"
                :key="index"
                :ref="el => codeInputs[index] = el"
                v-model="codeDigits[index]"
                type="text"
                maxlength="1"
                inputmode="numeric"
                pattern="[0-9]*"
                class="h-12 w-10 sm:h-13 sm:w-12 rounded-lg border border-input bg-background text-center text-lg sm:text-xl font-bold text-foreground transition-colors focus:border-primary focus:outline-none focus:ring-2 focus:ring-ring/20"
                @input="handleInput(index, $event)"
                @keydown="handleKeydown(index, $event)"
                @paste="handlePaste"
              />
            </div>
          </div>

          <!-- Timer -->
          <div class="text-center text-xs">
            <p v-if="countdown > 0" class="text-muted-foreground">
              {{ $t('ui.codeExpiresIn') }}
              <span class="font-semibold text-primary">{{ formatTime(countdown) }}</span>
            </p>
            <p v-else class="font-medium text-destructive">
              {{ $t('ui.kodeSudahKadaluarsa') }}
            </p>
          </div>

          <!-- Error / Success -->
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

          <div
            v-if="successMessage"
            class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-2.5 text-xs text-emerald-700 dark:text-emerald-300"
          >
            {{ $ui(successMessage) }}
          </div>

          <!-- Verify Button -->
          <button
            type="submit"
            :disabled="loading || !isCodeComplete"
            class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-xs transition-colors hover:bg-primary-600 disabled:pointer-events-none disabled:opacity-50"
          >
            <span
              v-if="loading"
              class="h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white"
            />
            <span>{{ loading ? $t('ui.verifying') : $t('ui.verify') }}</span>
          </button>

          <!-- Resend Code -->
          <div class="text-center">
            <button
              type="button"
              :disabled="resendCooldown > 0 || resending"
              @click="handleResend"
              class="text-xs font-medium text-primary transition-colors hover:underline disabled:cursor-not-allowed disabled:opacity-50"
            >
              <template v-if="resending">{{ $t('ui.resending') }}</template>
              <template v-else-if="resendCooldown > 0">{{ $t('ui.resendCode2') }}{{ resendCooldown }}{{ $t('ui.s') }}</template>
              <template v-else>{{ $t('ui.resendCode') }}</template>
            </button>
          </div>
        </form>
      </div>
    </div>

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
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowLeftIcon, ShieldCheckIcon, SunIcon, MoonIcon } from '@heroicons/vue/24/outline'

import { uiText } from '../../utils/uiText'
import { isPageLoadError } from '../../utils/pageLoadError'
import { useAuthStore } from '../../stores/auth'
import { useThemeStore } from '../../stores/theme'
import LanguageSwitcher from '../../components/LanguageSwitcher.vue'

const router = useRouter()
const authStore = useAuthStore()
const themeStore = useThemeStore()

const codeDigits = ref(['', '', '', '', '', ''])
const codeInputs = ref([])

const loading = ref(false)
const resending = ref(false)
const error = ref('')
const pageLoadFailed = ref(false)
const reloadPage = () => window.location.reload()
const successMessage = ref('')

const countdown = ref(600)
const resendCooldown = ref(0)
let countdownInterval = null
let resendInterval = null

const maskedEmail = computed(() => authStore.twoFactorEmail || '***@***.com')
const isCodeComplete = computed(() => codeDigits.value.every((d) => d !== ''))

const handleInput = (index, event) => {
  const value = event.target.value
  if (!/^\d*$/.test(value)) {
    codeDigits.value[index] = ''
    return
  }
  if (value && index < 5) {
    codeInputs.value[index + 1]?.focus()
  }
}

const handleKeydown = (index, event) => {
  if (event.key === 'Backspace' && !codeDigits.value[index] && index > 0) {
    codeInputs.value[index - 1]?.focus()
  }
}

const handlePaste = (event) => {
  event.preventDefault()
  const pastedData = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6)
  for (let i = 0; i < pastedData.length; i++) {
    codeDigits.value[i] = pastedData[i]
  }
  const nextIndex = Math.min(pastedData.length, 5)
  codeInputs.value[nextIndex]?.focus()
}

const formatTime = (seconds) => {
  const mins = Math.floor(seconds / 60)
  const secs = seconds % 60
  return `${mins}:${secs.toString().padStart(2, '0')}`
}

const handleVerify = async () => {
  if (!isCodeComplete.value) return

  loading.value = true
  error.value = ''
  pageLoadFailed.value = false

  try {
    const code = codeDigits.value.join('')
    await authStore.verify2fa(code)
    await router.push('/dashboard')
  } catch (err) {
    pageLoadFailed.value = isPageLoadError(err)
    error.value = pageLoadFailed.value
      ? uiText('authNavigation.failed')
      : err.response?.data?.message || 'Kode verifikasi tidak valid.'
    codeDigits.value = ['', '', '', '', '', '']
    codeInputs.value[0]?.focus()
  } finally {
    loading.value = false
  }
}

const handleResend = async () => {
  resending.value = true
  error.value = ''
  pageLoadFailed.value = false
  successMessage.value = ''

  try {
    await authStore.resend2faCode()
    successMessage.value = 'Kode verifikasi baru telah dikirim.'
    countdown.value = 600
    resendCooldown.value = 60
    resendInterval = setInterval(() => {
      resendCooldown.value--
      if (resendCooldown.value <= 0) {
        clearInterval(resendInterval)
      }
    }, 1000)

    codeDigits.value = ['', '', '', '', '', '']
    codeInputs.value[0]?.focus()
  } catch (err) {
    error.value = err.response?.data?.message || uiText('Gagal mengirim ulang kode.')
  } finally {
    resending.value = false
  }
}

onMounted(() => {
  themeStore.init()
  if (!authStore.twoFactorChallenge) {
    router.push('/login')
    return
  }
  codeInputs.value[0]?.focus()
  countdownInterval = setInterval(() => {
    if (countdown.value > 0) {
      countdown.value--
    }
  }, 1000)
})

onUnmounted(() => {
  if (countdownInterval) clearInterval(countdownInterval)
  if (resendInterval) clearInterval(resendInterval)
})
</script>
