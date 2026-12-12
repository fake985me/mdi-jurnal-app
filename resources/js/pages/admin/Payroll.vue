<template>
  <div class="space-y-6 min-w-0">
    <!-- DropX Page Header -->
    <PageHeader
      :title="locale === 'id' ? 'Sistem Penggajian & Absensi' : 'Payroll & Attendance System'"
      :description="locale === 'id' ? 'Hitung gaji, lembur PP 35/2021, BPJS Kesehatan/TK, dan PPh 21 TER otomatis dari upload Excel Format Absen.' : 'Calculate salaries, PP 35/2021 overtime, BPJS, and PPh 21 TER from Format Absen Excel uploads.'"
    >
      <template #actions>
        <button type="button" class="btn-outline text-xs sm:text-sm" @click="handleDownloadTemplate">
          <ArrowDownTrayIcon class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
          <span>{{ locale === 'id' ? 'Template Format Absen.xlsx' : 'Download Attendance Template' }}</span>
        </button>
        <button type="button" class="btn-primary text-xs sm:text-sm" @click="openNewRunPanel">
          <PlusIcon class="h-4 w-4" />
          <span>{{ locale === 'id' ? 'Buat Penggajian Baru' : 'New Payroll Run' }}</span>
        </button>
      </template>
    </PageHeader>

    <!-- Inline Global Feedback Banner -->
    <div
      v-if="banner.message"
      :class="[
        'flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs sm:text-sm animate-fade-in-down',
        banner.type === 'error'
          ? 'border-destructive/30 bg-destructive/10 text-destructive'
          : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
      ]"
    >
      <span>{{ banner.message }}</span>
      <button type="button" class="rounded p-1 hover:bg-black/5" @click="banner.message = ''">
        <XMarkIcon class="h-4 w-4" />
      </button>
    </div>

    <!-- 4 DropX Gradient Summary Cards -->
    <div class="stagger grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <GradientCard
        :title="locale === 'id' ? 'Total Periode Payroll' : 'Payroll Runs'"
        :value="summary.total_runs ?? 0"
        :subtitle="`${summary.draft_runs ?? 0} Draft · ${summary.paid_runs ?? 0} ${locale === 'id' ? 'Dibayar' : 'Paid'}`"
        variant="primary"
      >
        <template #icon><CalendarDaysIcon class="h-4 w-4 text-white" /></template>
      </GradientCard>

      <GradientCard
        :title="locale === 'id' ? 'Total Gaji Dibayar' : 'Total Net Paid'"
        :value="'Rp ' + formatMoney(summary.total_paid_net)"
        :subtitle="locale === 'id' ? 'Akumulasi take-home pay lunas' : 'Accumulated paid payroll'"
        variant="success"
      >
        <template #icon><BanknotesIcon class="h-4 w-4 text-white" /></template>
      </GradientCard>

      <GradientCard
        :title="locale === 'id' ? 'Karyawan Aktif' : 'Active Employees'"
        :value="summary.active_employees ?? employees.length"
        :subtitle="locale === 'id' ? 'Terdaftar pada master karyawan' : 'Registered in employee master'"
        variant="ocean"
      >
        <template #icon><UsersIcon class="h-4 w-4 text-white" /></template>
      </GradientCard>

      <GradientCard
        :title="locale === 'id' ? 'Periode Aktif Dipilih' : 'Selected Run Net'"
        :value="activeRun ? 'Rp ' + formatMoney(activeRun.total_net) : '—'"
        :subtitle="activeRun ? `${activeRun.total_employees} ${locale === 'id' ? 'karyawan' : 'employees'}` : (locale === 'id' ? 'Pilih periode di bawah' : 'Select a run below')"
        variant="purple"
      >
        <template #icon><DocumentCheckIcon class="h-4 w-4 text-white" /></template>
      </GradientCard>
    </div>

    <!-- Main Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-border pb-3">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        type="button"
        :class="[
          'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs sm:text-sm font-medium transition-colors',
          activeTab === tab.id
            ? 'bg-primary text-primary-foreground shadow-xs'
            : 'bg-card border border-border text-muted-foreground hover:text-foreground'
        ]"
        @click="activeTab = tab.id"
      >
        <component :is="tab.icon" class="h-4 w-4" />
        <span>{{ tab.label }}</span>
      </button>
    </div>

    <!-- ================================================================ -->
    <!-- TAB 1: PAYROLL RUNS & ATTENDANCE IMPORT                          -->
    <!-- ================================================================ -->
    <div v-if="activeTab === 'payroll'" class="space-y-6">
      <!-- Inline Create New Payroll Run + Upload Format Absen.xlsx -->
      <div
        v-if="showNewRunPanel"
        class="rounded-xl border border-primary/35 bg-card p-5 shadow-card animate-fade-in-down space-y-4"
      >
        <div class="flex items-start justify-between gap-3">
          <div>
            <h2 class="text-sm font-semibold text-foreground">
              {{ locale === 'id' ? 'Buat Periode Penggajian & Upload Format Absen.xlsx' : 'Create Payroll Run & Upload Attendance Excel' }}
            </h2>
            <p class="text-xs text-muted-foreground mt-0.5">
              {{ locale === 'id' ? 'Upload file Excel sesuai struktur Format Absen.xlsx (kolom NO, NAMA, TGL, HARI, C/In, C/Out, Jam Kerja Wajar, Realisasi, OVERTIME, KETERANGAN, ON SITE/REMOTE).' : 'Upload an Excel workbook matching Format Absen.xlsx.' }}
            </p>
          </div>
          <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showNewRunPanel = false">
            <XMarkIcon class="h-4 w-4" />
          </button>
        </div>

        <form @submit.prevent="createPayrollRun" class="space-y-4">
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Nama Periode Penggajian *' : 'Payroll Period Title *' }}
              </label>
              <input v-model="newRunForm.title" type="text" required class="input h-9" placeholder="Contoh: Penggajian Periode Agustus 2026" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Tanggal Mulai *' : 'Period Start *' }}
              </label>
              <input v-model="newRunForm.period_start" type="date" required class="input h-9" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Tanggal Akhir *' : 'Period End *' }}
              </label>
              <input v-model="newRunForm.period_end" type="date" required class="input h-9" />
            </div>

            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Pola Hari Kerja' : 'Work Pattern' }}
              </label>
              <select v-model="newRunForm.work_pattern" class="input h-9 py-1">
                <option value="5_day">5 Hari Kerja (Sen–Jum, Sab/Min Libur)</option>
                <option value="6_day">6 Hari Kerja (Sen–Sab, Min Libur)</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Hari Kerja Pembagi Prorata' : 'Working Days / Month' }}
              </label>
              <input v-model.number="newRunForm.working_days_count" type="number" min="1" max="31" class="input h-9" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'PPh 21 (TER PP 58/2023)' : 'Income Tax (PPh 21)' }}
              </label>
              <select v-model="newRunForm.pph21_borne_by" class="input h-9 py-1">
                <option value="employee">{{ locale === 'id' ? 'Dipotong dari Gaji Karyawan' : 'Deducted from Employee' }}</option>
                <option value="company">{{ locale === 'id' ? 'Ditanggung Perusahaan' : 'Borne by Company' }}</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-foreground">
                {{ locale === 'id' ? 'Kaitkan Proyek (Opsional)' : 'Link Project (Optional)' }}
              </label>
              <select v-model="newRunForm.project_investment_id" class="input h-9 py-1">
                <option :value="null">{{ locale === 'id' ? 'Operasional Umum (Semua)' : 'General Operations' }}</option>
                <option v-for="prj in projects" :key="prj.id" :value="prj.id">
                  {{ prj.project_code }} — {{ prj.project_name }}
                </option>
              </select>
            </div>
          </div>

          <!-- Multi-File Excel Upload & Drag-Drop Box -->
          <div
            :class="[
              'rounded-xl border-2 border-dashed p-4 transition-colors',
              isDraggingNewRun ? 'border-primary bg-primary/8' : 'border-border bg-muted/35'
            ]"
            @dragover.prevent="isDraggingNewRun = true"
            @dragleave.prevent="isDraggingNewRun = false"
            @drop.prevent="handleDropNewRunFiles"
          >
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p class="text-xs font-semibold text-foreground">
                  {{ locale === 'id' ? 'Upload Banyak File Excel Absensi (.xlsx / .xls / .csv)' : 'Upload Multiple Attendance Workbooks (.xlsx / .xls / .csv)' }}
                </p>
                <p class="text-[11px] text-muted-foreground mt-0.5">
                  {{ locale === 'id' ? 'Bisa pilih atau seret beberapa file sekaligus (misal 1 file per karyawan). Lembur hanya dihitung jika kolom KETERANGAN berisi "lembur".' : 'Select or drop multiple files at once. Overtime is only counted when KETERANGAN contains "lembur".' }}
                </p>
              </div>
              <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                  v-if="newRunUpload.files.length > 0"
                  type="button"
                  class="btn-outline h-8 px-2.5 text-xs text-destructive"
                  @click="clearNewRunFiles"
                >
                  Bersihkan ({{ newRunUpload.files.length }})
                </button>
                <label class="btn-outline cursor-pointer text-xs shrink-0">
                  <ArrowUpTrayIcon class="h-4 w-4 text-primary" />
                  <span>{{ locale === 'id' ? (newRunUpload.files.length ? '+ Tambah File Excel' : 'Pilih Banyak File Excel') : 'Choose Excel Files' }}</span>
                  <input type="file" multiple accept=".xlsx,.xls,.csv" class="hidden" @change="handleNewRunExcelSelect" />
                </label>
              </div>
            </div>

            <div v-if="newRunUpload.error" class="mt-2 whitespace-pre-line text-xs text-destructive">
              {{ newRunUpload.error }}
            </div>

            <div v-if="newRunUpload.files.length > 0" class="mt-3 space-y-2">
              <div class="flex flex-wrap items-center gap-2 text-xs text-emerald-700 dark:text-emerald-300">
                <span class="rounded-md bg-emerald-500/15 px-2 py-0.5 font-semibold">
                  {{ newRunUpload.files.length }} file &bull; {{ newRunUpload.rows.length }} baris absensi
                </span>
                <span>Karyawan: <strong>{{ newRunUpload.employees.join(', ') }}</strong></span>
                <span v-if="newRunUpload.periodStart">({{ newRunUpload.periodStart }} s/d {{ newRunUpload.periodEnd }})</span>
              </div>

              <div class="flex flex-wrap gap-2">
                <div
                  v-for="(f, idx) in newRunUpload.files"
                  :key="f.name + idx"
                  class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-2.5 py-1 text-xs"
                >
                  <span class="font-medium text-foreground truncate max-w-[200px]">{{ f.name }}</span>
                  <span class="text-[11px] text-muted-foreground">{{ f.rows.length }} baris</span>
                  <button
                    type="button"
                    class="rounded text-muted-foreground hover:text-destructive"
                    title="Hapus file ini"
                    @click="removeNewRunFile(idx)"
                  >
                    <XMarkIcon class="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="flex justify-end gap-2">
            <button type="button" class="btn-outline h-9 text-xs" @click="showNewRunPanel = false">
              {{ $t('common.cancel') }}
            </button>
            <button type="submit" :disabled="savingRun" class="btn-primary h-9 text-xs">
              {{ savingRun ? 'Memproses...' : 'Simpan & Hitung Penggajian' }}
            </button>
          </div>
        </form>
      </div>

      <!-- Payroll Runs List + Detail Split -->
      <div class="grid grid-cols-1 gap-6 xl:grid-cols-12 min-w-0">
        <!-- Left: Runs Selector -->
        <div class="xl:col-span-4 rounded-xl border border-border bg-card shadow-card overflow-hidden flex flex-col">
          <div class="flex items-center justify-between border-b border-border px-4 py-3.5">
            <h2 class="text-sm font-semibold text-foreground">
              {{ locale === 'id' ? 'Riwayat Periode Penggajian' : 'Payroll Runs' }}
            </h2>
            <span class="rounded-md bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground">
              {{ runs.length }}
            </span>
          </div>

          <div v-if="loadingRuns" class="p-8 text-center text-xs text-muted-foreground">Memuat periode...</div>
          <div v-else-if="runs.length === 0" class="p-8 text-center text-xs text-muted-foreground">
            Belum ada periode penggajian. Klik <strong>Buat Penggajian Baru</strong> lalu upload file <code>Format Absen.xlsx</code>.
          </div>

          <div v-else class="divide-y divide-border/70 max-h-[640px] overflow-y-auto">
            <div
              v-for="r in runs"
              :key="r.id"
              :class="[
                'cursor-pointer p-4 transition-colors',
                activeRun?.id === r.id ? 'bg-primary/8 border-l-4 border-l-primary' : 'hover:bg-muted/50'
              ]"
              @click="selectRun(r.id)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate text-sm font-semibold text-foreground">{{ r.title }}</p>
                  <p class="mt-0.5 text-[11px] font-mono text-muted-foreground">{{ r.payroll_code }}</p>
                </div>
                <span :class="['shrink-0 rounded-md px-2 py-0.5 text-[11px] font-semibold capitalize', runStatusBadge(r.status)]">
                  {{ runStatusLabel(r.status) }}
                </span>
              </div>

              <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                <span>{{ r.period_start }} s/d {{ r.period_end }}</span>
                <span class="font-semibold text-foreground">Rp {{ formatMoney(r.total_net) }}</span>
              </div>
              <div class="mt-1 flex items-center justify-between text-[11px] text-muted-foreground">
                <span>{{ r.total_employees }} karyawan</span>
                <span v-if="r.project" class="truncate text-primary">{{ r.project.project_code }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Right: Active Payroll Run Workspace -->
        <div class="xl:col-span-8 space-y-5 min-w-0">
          <div v-if="!activeRun" class="rounded-xl border border-border bg-card p-10 text-center shadow-card">
            <DocumentTextIcon class="mx-auto h-10 w-10 text-muted-foreground/60" />
            <p class="mt-3 text-sm font-medium text-foreground">Pilih periode penggajian atau buat periode baru</p>
            <p class="mt-1 text-xs text-muted-foreground">Anda dapat mengunggah file absensi Excel kapan saja pada periode berstatus Draft.</p>
          </div>

          <template v-else>
            <!-- Run Summary & Action Toolbar -->
            <div class="rounded-xl border border-border bg-card p-5 shadow-card space-y-4">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base sm:text-lg font-semibold text-foreground">{{ activeRun.title }}</h2>
                    <span :class="['rounded-md px-2 py-0.5 text-xs font-semibold', runStatusBadge(activeRun.status)]">
                      {{ runStatusLabel(activeRun.status) }}
                    </span>
                  </div>
                  <p class="mt-1 text-xs text-muted-foreground">
                    Periode: <strong>{{ activeRun.period_start }}</strong> s/d <strong>{{ activeRun.period_end }}</strong>
                    &bull; Pola: {{ activeRun.work_pattern === '6_day' ? '6 Hari Kerja' : '5 Hari Kerja' }}
                    &bull; PPh 21: {{ activeRun.pph21_borne_by === 'company' ? 'Ditanggung Perusahaan' : 'Potong Karyawan (TER)' }}
                    <span v-if="activeRun.source_filename"> &bull; File: <span class="font-mono">{{ activeRun.source_filename }}</span></span>
                  </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                  <!-- Multi-File Merge / Append Attendance Excel -->
                  <label
                    v-if="activeRun.status === 'draft'"
                    class="btn-outline h-8 cursor-pointer px-3 text-xs"
                    :title="locale === 'id' ? 'Tambahkan 1 atau banyak file Excel karyawan ke periode ini tanpa menghapus data lain' : 'Add/merge multiple Excel files'"
                  >
                    <ArrowUpTrayIcon class="h-3.5 w-3.5 text-primary" />
                    <span>{{ locale === 'id' ? '+ Tambah Banyak Excel' : '+ Add Excel Files' }}</span>
                    <input type="file" multiple accept=".xlsx,.xls,.csv" class="hidden" @change="e => handleUploadIntoActiveRun(e, false)" />
                  </label>

                  <!-- Replace All Attendance Excel -->
                  <label
                    v-if="activeRun.status === 'draft' && (activeRun.attendance_records?.length || 0) > 0"
                    class="btn-outline h-8 cursor-pointer px-3 text-xs"
                    :title="locale === 'id' ? 'Ganti seluruh data absensi pada periode ini dengan file Excel baru' : 'Replace all attendance rows'"
                  >
                    <ArrowUpTrayIcon class="h-3.5 w-3.5 text-amber-600 dark:text-amber-400" />
                    <span>{{ locale === 'id' ? 'Ganti Semua Excel' : 'Replace All' }}</span>
                    <input type="file" multiple accept=".xlsx,.xls,.csv" class="hidden" @change="e => handleUploadIntoActiveRun(e, true)" />
                  </label>

                  <button
                    v-if="activeRun.status === 'draft'"
                    type="button"
                    class="btn-outline h-8 px-3 text-xs"
                    @click="recalculateActiveRun"
                  >
                    <ArrowPathIcon class="h-3.5 w-3.5" />
                    <span>Hitung Ulang</span>
                  </button>

                  <button
                    type="button"
                    class="btn-outline h-8 px-3 text-xs"
                    @click="exportRecap"
                  >
                    <ArrowDownTrayIcon class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                    <span>Export Excel</span>
                  </button>

                  <button
                    v-if="activeRun.status === 'draft'"
                    type="button"
                    class="btn-primary h-8 px-3 text-xs"
                    @click="finalizeActiveRun"
                  >
                    Finalisasi
                  </button>

                  <button
                    v-if="activeRun.status === 'finalized'"
                    type="button"
                    class="btn-outline h-8 px-3 text-xs"
                    @click="reopenActiveRun"
                  >
                    Buka Draft
                  </button>

                  <button
                    v-if="activeRun.status !== 'paid'"
                    type="button"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                    @click="openPayPanel"
                  >
                    <CheckCircleIcon class="h-3.5 w-3.5" />
                    <span>Bayar Gaji</span>
                  </button>

                  <!-- Inline Delete Draft Confirmation -->
                  <template v-if="activeRun.status !== 'paid'">
                    <template v-if="confirmDeleteRunId === activeRun.id">
                      <button type="button" class="btn-danger h-8 px-2.5 text-xs" @click="deleteActiveRun">Ya, Hapus</button>
                      <button type="button" class="btn-outline h-8 px-2.5 text-xs" @click="confirmDeleteRunId = null">Batal</button>
                    </template>
                    <button
                      v-else
                      type="button"
                      class="btn-outline h-8 px-2.5 text-xs text-destructive hover:bg-destructive/10"
                      @click="confirmDeleteRunId = activeRun.id"
                    >
                      Hapus
                    </button>
                  </template>
                </div>
              </div>

              <!-- 4 Financial Metrics for Selected Run -->
              <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 border-t border-border pt-4">
                <div class="rounded-lg bg-muted/50 p-3">
                  <p class="text-[11px] text-muted-foreground">Total Pendapatan Bruto</p>
                  <p class="mt-1 text-sm sm:text-base font-bold text-foreground">Rp {{ formatMoney(activeRun.total_gross) }}</p>
                </div>
                <div class="rounded-lg bg-red-500/8 p-3">
                  <p class="text-[11px] text-muted-foreground">Total Potongan (Absen/BPJS/PPh)</p>
                  <p class="mt-1 text-sm sm:text-base font-bold text-destructive">Rp {{ formatMoney(activeRun.total_deductions) }}</p>
                </div>
                <div class="rounded-lg bg-blue-500/8 p-3">
                  <p class="text-[11px] text-muted-foreground">BPJS Ditanggung Perusahaan</p>
                  <p class="mt-1 text-sm sm:text-base font-bold text-blue-600 dark:text-blue-400">Rp {{ formatMoney(activeRun.total_employer_bpjs) }}</p>
                </div>
                <div class="rounded-lg bg-emerald-500/10 p-3">
                  <p class="text-[11px] text-muted-foreground">Total Take-Home Pay</p>
                  <p class="mt-1 text-sm sm:text-base font-bold text-emerald-600 dark:text-emerald-400">Rp {{ formatMoney(activeRun.total_net) }}</p>
                </div>
              </div>

              <div v-if="activeRun.status === 'paid' && activeRun.expense" class="rounded-lg border border-emerald-500/25 bg-emerald-500/8 px-3.5 py-2.5 text-xs text-emerald-700 dark:text-emerald-300">
                Pembayaran selesai pada {{ activeRun.pay_date }} &bull; Tercatat di Biaya/Expense <strong>{{ activeRun.expense.expense_number }}</strong>
                <span v-if="activeRun.bank_account"> melalui {{ activeRun.bank_account.bank_name }} ({{ activeRun.bank_account.account_number }})</span>.
              </div>
            </div>

            <!-- Inline Pay Run Panel -->
            <div
              v-if="showPayPanel"
              class="rounded-xl border border-emerald-500/35 bg-card p-5 shadow-card animate-fade-in-down space-y-4"
            >
              <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-foreground">Konfirmasi Pembayaran Penggajian</h3>
                <button type="button" class="text-muted-foreground hover:text-foreground" @click="showPayPanel = false">
                  <XMarkIcon class="h-4 w-4" />
                </button>
              </div>
              <form @submit.prevent="submitPayRun" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                  <label class="mb-1 block text-xs font-medium text-foreground">Tanggal Pembayaran *</label>
                  <input v-model="payForm.pay_date" type="date" required class="input h-9" />
                </div>
                <div class="flex items-end pb-1">
                  <label class="inline-flex items-center gap-2 text-xs font-medium text-foreground cursor-pointer">
                    <input v-model="payForm.record_as_expense" type="checkbox" class="h-4 w-4 rounded" />
                    <span>Catat ke Biaya &amp; Rekening Bank</span>
                  </label>
                </div>
                <div v-if="payForm.record_as_expense">
                  <label class="mb-1 block text-xs font-medium text-foreground">Rekening Bank *</label>
                  <select v-model="payForm.bank_account_id" required class="input h-9 py-1">
                    <option v-for="acc in bankAccounts" :key="acc.id" :value="acc.id">
                      {{ acc.bank_name }} — {{ acc.account_number }}
                    </option>
                  </select>
                </div>
                <div v-if="payForm.record_as_expense">
                  <label class="mb-1 block text-xs font-medium text-foreground">Metode</label>
                  <select v-model="payForm.payment_method" class="input h-9 py-1">
                    <option value="transfer">Transfer Bank</option>
                    <option value="cash">Tunai / Kas</option>
                  </select>
                </div>
                <div class="sm:col-span-2 lg:col-span-4 flex justify-end gap-2">
                  <button type="button" class="btn-outline h-9 text-xs" @click="showPayPanel = false">Batal</button>
                  <button type="submit" :disabled="savingPay" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-emerald-600 px-4 text-xs font-semibold text-white hover:bg-emerald-700">
                    {{ savingPay ? 'Memproses...' : `Bayar Rp ${formatMoney(activeRun.total_net)}` }}
                  </button>
                </div>
              </form>
            </div>

            <!-- Unmatched Employee Quick Registration Bar (Inline) -->
            <div
              v-if="unmatchedNames.length > 0 && activeRun.status === 'draft'"
              class="rounded-xl border border-amber-500/40 bg-amber-500/8 p-4 space-y-3"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-xs font-semibold text-amber-800 dark:text-amber-300">
                    {{ unmatchedNames.length }} nama di file absensi belum ada di Master Karyawan (gaji pokok masih Rp 0):
                  </p>
                  <p class="text-[11px] text-muted-foreground">
                    Klik nama berikut untuk mendaftarkan gaji pokok &amp; tunjangan secara cepat lalu hitung ulang otomatis:
                  </p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="uName in unmatchedNames"
                    :key="uName"
                    type="button"
                    class="rounded-lg border border-amber-500/40 bg-card px-2.5 py-1 text-xs font-semibold text-foreground hover:border-primary hover:text-primary"
                    @click="openQuickRegister(uName)"
                  >
                    + Daftarkan "{{ uName }}"
                  </button>
                </div>
              </div>

              <!-- Quick Register Inline Form -->
              <form
                v-if="quickRegForm.open"
                @submit.prevent="submitQuickRegister"
                class="grid grid-cols-1 gap-3 border-t border-amber-500/30 pt-3 sm:grid-cols-2 lg:grid-cols-6"
              >
                <div class="lg:col-span-2">
                  <label class="mb-1 block text-[11px] font-medium">Nama Karyawan</label>
                  <input v-model="quickRegForm.name" type="text" required class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Jabatan</label>
                  <input v-model="quickRegForm.position" type="text" class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Status PTKP</label>
                  <select v-model="quickRegForm.ptkp_status" class="input h-8 py-1 text-xs">
                    <option v-for="ptkp in ptkpOptions" :key="ptkp" :value="ptkp">{{ ptkp }}</option>
                  </select>
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Gaji Pokok (Rp)</label>
                  <input v-model.number="quickRegForm.basic_salary" type="number" min="0" required class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Tunj. Tetap (Rp)</label>
                  <input v-model.number="quickRegForm.fixed_allowance" type="number" min="0" class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Makan / Hari (Rp)</label>
                  <input v-model.number="quickRegForm.meal_allowance" type="number" min="0" class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">Transport / Hari (Rp)</label>
                  <input v-model.number="quickRegForm.transport_allowance" type="number" min="0" class="input h-8 text-xs" />
                </div>
                <div>
                  <label class="mb-1 block text-[11px] font-medium">On-Site / Hari (Rp)</label>
                  <input v-model.number="quickRegForm.onsite_allowance" type="number" min="0" class="input h-8 text-xs" />
                </div>
                <div class="lg:col-span-3 flex items-end justify-end gap-2">
                  <button type="button" class="btn-outline h-8 px-3 text-xs" @click="quickRegForm.open = false">Batal</button>
                  <button type="submit" class="btn-primary h-8 px-3 text-xs">Simpan &amp; Hitung Gaji</button>
                </div>
              </form>
            </div>

            <!-- Sub-view Switcher inside Active Run: Salary Recap vs Daily Attendance Log vs Inline Slip -->
            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                :class="[
                  'rounded-lg border px-3 py-1.5 text-xs font-medium',
                  runSubTab === 'items' ? 'border-primary bg-primary/10 text-primary font-semibold' : 'border-border bg-card text-muted-foreground'
                ]"
                @click="runSubTab = 'items'"
              >
                Rincian Gaji ({{ activeRun.items?.length || 0 }})
              </button>
              <button
                type="button"
                :class="[
                  'rounded-lg border px-3 py-1.5 text-xs font-medium',
                  runSubTab === 'attendance' ? 'border-primary bg-primary/10 text-primary font-semibold' : 'border-border bg-card text-muted-foreground'
                ]"
                @click="runSubTab = 'attendance'"
              >
                Log Absensi Harian ({{ activeRun.attendance_records?.length || 0 }})
              </button>
            </div>

            <!-- Inline Printable Payslip Preview Card -->
            <div
              v-if="selectedSlipItem"
              class="rounded-xl border border-primary/35 bg-card p-6 shadow-card space-y-5 animate-fade-in-down"
            >
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                <div>
                  <h3 class="text-sm font-semibold text-foreground">
                    Slip Gaji Karyawan — {{ selectedSlipItem.employee_name }}
                  </h3>
                  <p class="text-xs text-muted-foreground">{{ activeRun.title }} ({{ activeRun.period_start }} s/d {{ activeRun.period_end }})</p>
                </div>
                <div class="flex items-center gap-2">
                  <button type="button" class="btn-primary h-8 px-3 text-xs" @click="printSelectedSlip">
                    <PrinterIcon class="h-3.5 w-3.5" />
                    <span>Cetak Slip Gaji</span>
                  </button>
                  <button type="button" class="btn-outline h-8 px-3 text-xs" @click="selectedSlipItem = null">
                    Tutup
                  </button>
                </div>
              </div>

              <!-- Slip Paper Content -->
              <div ref="slipPrintRef" class="print-preview-paper rounded-xl border border-border bg-white p-6 text-gray-900 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 pb-4">
                  <div>
                    <h4 class="text-base font-bold text-gray-900">{{ settings.company_name || 'PT MDI Jurnal Indonesia' }}</h4>
                    <p class="text-xs text-gray-500">SLIP GAJI RESMI KARYAWAN (CONFIDENTIAL)</p>
                  </div>
                  <div class="text-right text-xs text-gray-600">
                    <p class="font-semibold text-gray-900">{{ activeRun.payroll_code }}</p>
                    <p>Periode: {{ activeRun.period_start }} s/d {{ activeRun.period_end }}</p>
                    <p>Status: {{ runStatusLabel(activeRun.status) }}</p>
                  </div>
                </div>

                <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4 bg-gray-50 p-3 rounded-lg border border-gray-200">
                  <div>
                    <span class="text-gray-500">Nama / NIP</span>
                    <p class="font-semibold text-gray-900">{{ selectedSlipItem.employee_name }}</p>
                    <p class="font-mono text-[11px] text-gray-600">{{ selectedSlipItem.employee_code || '-' }}</p>
                  </div>
                  <div>
                    <span class="text-gray-500">Jabatan / Divisi</span>
                    <p class="font-semibold text-gray-900">{{ selectedSlipItem.position || '-' }}</p>
                    <p class="text-[11px] text-gray-600">{{ selectedSlipItem.department || '-' }}</p>
                  </div>
                  <div>
                    <span class="text-gray-500">PTKP / Kategori TER</span>
                    <p class="font-semibold text-gray-900">{{ selectedSlipItem.ptkp_status }} (TER {{ selectedSlipItem.ter_category }})</p>
                    <p class="text-[11px] text-gray-600">Tarif: {{ selectedSlipItem.calculation_snapshot?.ter_rate_percent ?? 0 }}%</p>
                  </div>
                  <div>
                    <span class="text-gray-500">Kehadiran &amp; Lembur</span>
                    <p class="font-semibold text-gray-900">Hadir {{ selectedSlipItem.present_days }} hr ({{ selectedSlipItem.onsite_days }} On-Site)</p>
                    <p class="text-[11px] text-gray-600">Lembur: {{ selectedSlipItem.overtime_hours }} jam ({{ selectedSlipItem.overtime_converted_hours }} jam bobot)</p>
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-2 text-xs">
                  <!-- Pendapatan -->
                  <div class="space-y-2">
                    <h5 class="border-b border-gray-200 pb-1.5 font-bold uppercase tracking-wider text-gray-700">A. Penerimaan / Pendapatan</h5>
                    <div class="flex justify-between"><span>Gaji Pokok</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.basic_salary) }}</span></div>
                    <div class="flex justify-between"><span>Tunjangan Tetap</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.fixed_allowance) }}</span></div>
                    <div class="flex justify-between"><span>Tunjangan Makan ({{ selectedSlipItem.present_days }} hr)</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.meal_allowance_total) }}</span></div>
                    <div class="flex justify-between"><span>Tunjangan Transport ({{ selectedSlipItem.present_days }} hr)</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.transport_allowance_total) }}</span></div>
                    <div class="flex justify-between"><span>Tunjangan On-Site ({{ selectedSlipItem.onsite_days }} hr)</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.onsite_allowance_total) }}</span></div>
                    <div class="flex justify-between"><span>Tunjangan Lainnya</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.other_allowance) }}</span></div>
                    <div class="flex justify-between"><span>Upah Lembur (PP 35/2021)</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.overtime_pay) }}</span></div>
                    <div class="flex justify-between"><span>Bonus / Insentif</span><span class="font-mono">Rp {{ formatMoney(selectedSlipItem.bonus_amount) }}</span></div>
                    <div class="flex justify-between border-t border-gray-300 pt-2 font-bold text-gray-900">
                      <span>Total Penerimaan Bruto</span>
                      <span class="font-mono">Rp {{ formatMoney(selectedSlipItem.gross_salary) }}</span>
                    </div>
                  </div>

                  <!-- Potongan -->
                  <div class="space-y-2">
                    <h5 class="border-b border-gray-200 pb-1.5 font-bold uppercase tracking-wider text-gray-700">B. Potongan</h5>
                    <div class="flex justify-between"><span>Potongan Alpa ({{ selectedSlipItem.absent_days }} hr)</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.absence_deduction) }}</span></div>
                    <div class="flex justify-between"><span>Potongan Terlambat ({{ selectedSlipItem.late_count }}x / {{ selectedSlipItem.late_minutes }} mnt)</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.late_deduction) }}</span></div>
                    <div class="flex justify-between"><span>BPJS Kesehatan ({{ settings.bpjs_kesehatan_employee_rate }}%)</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.bpjs_kesehatan_employee) }}</span></div>
                    <div class="flex justify-between"><span>BPJS Ketenagakerjaan - JHT ({{ settings.bpjs_jht_employee_rate }}%)</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.bpjs_jht_employee) }}</span></div>
                    <div class="flex justify-between"><span>BPJS Ketenagakerjaan - JP ({{ settings.bpjs_jp_employee_rate }}%)</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.bpjs_jp_employee) }}</span></div>
                    <div class="flex justify-between">
                      <span>PPh Pasal 21 (TER {{ selectedSlipItem.ter_category }}){{ activeRun.pph21_borne_by === 'company' ? ' [Ditanggung Perusahaan]' : '' }}</span>
                      <span class="font-mono text-red-600">Rp {{ formatMoney(activeRun.pph21_borne_by === 'company' ? 0 : selectedSlipItem.pph21_amount) }}</span>
                    </div>
                    <div class="flex justify-between"><span>Potongan Lain / Kasbon</span><span class="font-mono text-red-600">Rp {{ formatMoney(selectedSlipItem.other_deduction) }}</span></div>
                    <div class="flex justify-between border-t border-gray-300 pt-2 font-bold text-red-700">
                      <span>Total Potongan Karyawan</span>
                      <span class="font-mono">Rp {{ formatMoney(selectedSlipItem.total_deductions) }}</span>
                    </div>
                  </div>
                </div>

                <!-- Take Home Pay Highlight -->
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-indigo-50 border border-indigo-200 px-4 py-3">
                  <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-indigo-800">Gaji Bersih Diterima (Take-Home Pay)</p>
                    <p v-if="selectedSlipItem.employee?.bank_name" class="text-[11px] text-indigo-700">
                      Transfer ke: {{ selectedSlipItem.employee.bank_name }} — {{ selectedSlipItem.employee.bank_account_number }} ({{ selectedSlipItem.employee.bank_account_name || selectedSlipItem.employee_name }})
                    </p>
                  </div>
                  <p class="text-xl font-bold font-mono text-indigo-700">Rp {{ formatMoney(selectedSlipItem.net_salary) }}</p>
                </div>

                <!-- Employer BPJS Info -->
                <div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-2.5 text-[11px] text-gray-600 flex flex-wrap justify-between gap-2">
                  <span>Iuran Perusahaan (Tidak memotong gaji): BPJS Kes Rp {{ formatMoney(selectedSlipItem.bpjs_kesehatan_company) }} &bull; JHT Rp {{ formatMoney(selectedSlipItem.bpjs_jht_company) }} &bull; JP Rp {{ formatMoney(selectedSlipItem.bpjs_jp_company) }} &bull; JKK Rp {{ formatMoney(selectedSlipItem.bpjs_jkk_company) }} &bull; JKM Rp {{ formatMoney(selectedSlipItem.bpjs_jkm_company) }}</span>
                  <strong>Total Perusahaan: Rp {{ formatMoney(selectedSlipItem.total_company_bpjs) }}</strong>
                </div>
              </div>
            </div>

            <!-- Sub-tab 1: Payroll Items Table -->
            <div v-if="runSubTab === 'items'" class="rounded-xl border border-border bg-card shadow-card overflow-hidden">
              <div class="overflow-x-auto">
                <table class="data-table w-full min-w-[780px]">
                  <thead>
                    <tr class="border-b border-border bg-muted/50 text-left">
                      <th class="px-4 py-3">Karyawan</th>
                      <th class="px-3 py-3">Kehadiran &amp; Lembur</th>
                      <th class="px-3 py-3 text-right">Pendapatan Bruto</th>
                      <th class="px-3 py-3 text-right">Potongan &amp; PPh 21</th>
                      <th class="px-3 py-3 text-right">Take-Home Pay</th>
                      <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-border/70">
                    <template v-for="item in activeRun.items || []" :key="item.id">
                      <tr class="hover:bg-muted/40">
                        <td class="px-4 py-3">
                          <div class="font-semibold text-sm text-foreground">{{ item.employee_name }}</div>
                          <div class="text-[11px] text-muted-foreground">
                            {{ item.position || 'Belum terdaftar' }} &bull; PTKP {{ item.ptkp_status }} (TER {{ item.ter_category }})
                          </div>
                        </td>
                        <td class="px-3 py-3 text-xs">
                          <div class="flex flex-wrap gap-1">
                            <span class="rounded bg-emerald-500/12 px-1.5 py-0.5 text-emerald-700 dark:text-emerald-300 font-medium">
                              Hadir {{ item.present_days }}h
                            </span>
                            <span v-if="item.onsite_days > 0" class="rounded bg-cyan-500/12 px-1.5 py-0.5 text-cyan-700 dark:text-cyan-300">
                              On-Site {{ item.onsite_days }}h
                            </span>
                            <span v-if="item.absent_days > 0" class="rounded bg-red-500/12 px-1.5 py-0.5 text-red-600 dark:text-red-300">
                              Alpa {{ item.absent_days }}h
                            </span>
                            <span v-if="item.late_count > 0" class="rounded bg-amber-500/12 px-1.5 py-0.5 text-amber-700 dark:text-amber-300">
                              Telat {{ item.late_count }}x
                            </span>
                          </div>
                          <p class="mt-1 text-[11px] text-muted-foreground">
                            Lembur: {{ item.overtime_hours }}j (bobot {{ item.overtime_converted_hours }}j = Rp {{ formatMoney(item.overtime_pay) }})
                          </p>
                        </td>
                        <td class="px-3 py-3 text-right text-xs">
                          <p class="font-semibold text-foreground font-mono">Rp {{ formatMoney(item.gross_salary) }}</p>
                          <p class="text-[11px] text-muted-foreground">Pokok Rp {{ formatMoney(item.basic_salary) }}</p>
                        </td>
                        <td class="px-3 py-3 text-right text-xs">
                          <p class="font-semibold text-destructive font-mono">-Rp {{ formatMoney(item.total_deductions) }}</p>
                          <p class="text-[11px] text-muted-foreground">
                            BPJS Rp {{ formatMoney(Number(item.bpjs_kesehatan_employee) + Number(item.bpjs_jht_employee) + Number(item.bpjs_jp_employee)) }} · PPh Rp {{ formatMoney(item.pph21_amount) }}
                          </p>
                        </td>
                        <td class="px-3 py-3 text-right">
                          <p class="font-bold text-sm font-mono text-emerald-600 dark:text-emerald-400">
                            Rp {{ formatMoney(item.net_salary) }}
                          </p>
                        </td>
                        <td class="px-4 py-3 text-right text-xs space-x-2 whitespace-nowrap">
                          <button type="button" class="font-semibold text-primary hover:underline" @click="selectedSlipItem = item">
                            Slip Gaji
                          </button>
                          <button
                            v-if="activeRun.status === 'draft'"
                            type="button"
                            class="font-medium text-muted-foreground hover:text-foreground"
                            @click="toggleEditItem(item)"
                          >
                            {{ editingItemId === item.id ? 'Batal' : 'Sesuaikan' }}
                          </button>
                        </td>
                      </tr>

                      <!-- Inline Adjustment Row -->
                      <tr v-if="editingItemId === item.id" class="bg-primary/5">
                        <td colspan="6" class="px-4 py-4">
                          <form @submit.prevent="saveItemAdjustment(item)" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                            <div>
                              <label class="mb-1 block text-[11px] font-medium">Kaitkan Master Karyawan</label>
                              <select v-model="itemEditForm.employee_id" class="input h-8 py-1 text-xs">
                                <option :value="null">— Belum Tertaut —</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                  {{ emp.employee_code }} — {{ emp.name }}
                                </option>
                              </select>
                            </div>
                            <div>
                              <label class="mb-1 block text-[11px] font-medium">Bonus / Insentif (Rp)</label>
                              <input v-model.number="itemEditForm.bonus_amount" type="number" min="0" class="input h-8 text-xs" />
                            </div>
                            <div>
                              <label class="mb-1 block text-[11px] font-medium">Potongan Lain / Kasbon (Rp)</label>
                              <input v-model.number="itemEditForm.other_deduction" type="number" min="0" class="input h-8 text-xs" />
                            </div>
                            <div class="sm:col-span-2">
                              <label class="mb-1 block text-[11px] font-medium">Catatan Slip Gaji</label>
                              <input v-model="itemEditForm.notes" type="text" class="input h-8 text-xs" placeholder="Keterangan bonus/kasbon..." />
                            </div>
                            <div class="flex items-end justify-end gap-2">
                              <button type="button" class="btn-outline h-8 px-3 text-xs" @click="editingItemId = null">Batal</button>
                              <button type="submit" class="btn-primary h-8 px-3 text-xs">Simpan</button>
                            </div>
                          </form>
                        </td>
                      </tr>
                    </template>
                    <tr v-if="!activeRun.items || activeRun.items.length === 0">
                      <td colspan="6" class="px-6 py-10 text-center text-xs text-muted-foreground">
                        Belum ada data karyawan pada periode ini. Klik <strong>Upload Absen.xlsx</strong> di atas.
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Sub-tab 2: Daily Attendance Records Table -->
            <div v-else class="rounded-xl border border-border bg-card shadow-card overflow-hidden">
              <div class="overflow-x-auto max-h-[520px]">
                <table class="data-table w-full min-w-[780px]">
                  <thead>
                    <tr class="border-b border-border bg-muted/50 text-left">
                      <th class="px-3 py-2.5">No</th>
                      <th class="px-3 py-2.5">Nama</th>
                      <th class="px-3 py-2.5">Tanggal</th>
                      <th class="px-3 py-2.5">C/In</th>
                      <th class="px-3 py-2.5">C/Out</th>
                      <th class="px-3 py-2.5 text-right">Realisasi / Wajar</th>
                      <th class="px-3 py-2.5 text-right">Overtime</th>
                      <th class="px-3 py-2.5">Status</th>
                      <th class="px-3 py-2.5">Mode</th>
                      <th class="px-3 py-2.5">Keterangan &amp; Uraian</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-border/70 text-xs">
                    <tr v-for="att in activeRun.attendance_records || []" :key="att.id" class="hover:bg-muted/40">
                      <td class="px-3 py-2 font-mono">{{ att.row_no }}</td>
                      <td class="px-3 py-2 font-medium text-foreground">{{ att.employee_name }}</td>
                      <td class="px-3 py-2 whitespace-nowrap">{{ att.work_date }} ({{ att.day_name }})</td>
                      <td class="px-3 py-2 font-mono">{{ att.check_in || '—' }}</td>
                      <td class="px-3 py-2 font-mono">{{ att.check_out || '—' }}</td>
                      <td class="px-3 py-2 text-right font-mono">{{ att.actual_hours }}j / {{ att.standard_hours }}j</td>
                      <td class="px-3 py-2 text-right font-mono">
                        <span v-if="Number(att.overtime_hours) > 0" class="font-semibold text-primary">
                          {{ att.overtime_hours }}j (×{{ att.overtime_converted_hours }}j)
                        </span>
                        <span v-else>0</span>
                      </td>
                      <td class="px-3 py-2">
                        <span :class="['rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase', attendanceStatusBadge(att.status)]">
                          {{ att.status }}
                        </span>
                        <span v-if="att.late_minutes > 0" class="ml-1 text-[10px] text-amber-600">+{{ att.late_minutes }}m</span>
                      </td>
                      <td class="px-3 py-2 capitalize">{{ att.work_mode }}</td>
                      <td class="px-3 py-2 max-w-[220px] truncate" :title="att.job_description || att.notes || ''">
                        {{ att.notes || att.job_description || '—' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- TAB 2: MASTER DATA KARYAWAN                                      -->
    <!-- ================================================================ -->
    <div v-if="activeTab === 'employees'" class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 shadow-card">
        <input
          v-model="empSearch"
          type="text"
          class="input h-9 max-w-sm text-xs"
          placeholder="Cari nama, NIP, divisi, atau jabatan..."
        />
        <button type="button" class="btn-primary h-9 text-xs" @click="openNewEmployee">
          <PlusIcon class="h-4 w-4" />
          <span>Tambah Karyawan</span>
        </button>
      </div>

      <!-- Inline Employee Create/Edit Panel (Zero Popup) -->
      <div
        v-if="empFormOpen"
        class="rounded-xl border border-primary/35 bg-card p-5 shadow-card animate-fade-in-down space-y-4"
      >
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold text-foreground">
            {{ empForm.id ? `Ubah Data Karyawan: ${empForm.name}` : 'Tambah Karyawan Baru' }}
          </h3>
          <button type="button" class="text-muted-foreground hover:text-foreground" @click="empFormOpen = false">
            <XMarkIcon class="h-4 w-4" />
          </button>
        </div>

        <form @submit.prevent="saveEmployee" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label class="mb-1 block text-xs font-medium">Nama Lengkap (sesuai kolom NAMA Excel) *</label>
            <input v-model="empForm.name" type="text" required class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Kode / NIP</label>
            <input v-model="empForm.employee_code" type="text" class="input h-9" placeholder="Otomatis jika kosong" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Departemen / Divisi</label>
            <input v-model="empForm.department" type="text" class="input h-9" placeholder="Contoh: Field Engineering" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Jabatan</label>
            <input v-model="empForm.position" type="text" class="input h-9" placeholder="Contoh: Teknisi FTTH" />
          </div>

          <div>
            <label class="mb-1 block text-xs font-medium">Status Kerja *</label>
            <select v-model="empForm.employment_status" class="input h-9 py-1">
              <option value="pkwtt">PKWTT (Karyawan Tetap)</option>
              <option value="pkwt">PKWT (Kontrak)</option>
              <option value="harian">Pekerja Harian / Lepas</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Status PTKP (PPh 21 TER) *</label>
            <select v-model="empForm.ptkp_status" class="input h-9 py-1">
              <option v-for="p in ptkpOptions" :key="p" :value="p">{{ p }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">NPWP</label>
            <input v-model="empForm.npwp" type="text" class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Proyek Default (Opsional)</label>
            <select v-model="empForm.project_investment_id" class="input h-9 py-1">
              <option :value="null">— Semua / Umum —</option>
              <option v-for="prj in projects" :key="prj.id" :value="prj.id">{{ prj.project_code }} — {{ prj.project_name }}</option>
            </select>
          </div>

          <div>
            <label class="mb-1 block text-xs font-medium">Gaji Pokok / Bulan (Rp) *</label>
            <input v-model.number="empForm.basic_salary" type="number" min="0" required class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Tunjangan Tetap / Bulan (Rp)</label>
            <input v-model.number="empForm.fixed_allowance" type="number" min="0" class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Tunjangan Makan / Hari Hadir (Rp)</label>
            <input v-model.number="empForm.meal_allowance" type="number" min="0" class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Tunjangan Transport / Hari Hadir (Rp)</label>
            <input v-model.number="empForm.transport_allowance" type="number" min="0" class="input h-9" />
          </div>

          <div>
            <label class="mb-1 block text-xs font-medium">Tunjangan On-Site / Hari (Rp)</label>
            <input v-model.number="empForm.onsite_allowance" type="number" min="0" class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Tunjangan Komunikasi/Lain (Rp)</label>
            <input v-model.number="empForm.other_allowance" type="number" min="0" class="input h-9" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Nama Bank</label>
            <input v-model="empForm.bank_name" type="text" class="input h-9" placeholder="BCA / Mandiri / BRI" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">No. Rekening</label>
            <input v-model="empForm.bank_account_number" type="text" class="input h-9" />
          </div>

          <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-3">
            <div class="flex flex-wrap items-center gap-5 text-xs">
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input v-model="empForm.bpjs_kesehatan_enrolled" type="checkbox" class="h-4 w-4 rounded" />
                <span>Ikut BPJS Kesehatan</span>
              </label>
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input v-model="empForm.bpjs_tk_enrolled" type="checkbox" class="h-4 w-4 rounded" />
                <span>Ikut BPJS Ketenagakerjaan (JHT/JP/JKK/JKM)</span>
              </label>
              <label class="inline-flex items-center gap-2 cursor-pointer">
                <input v-model="empForm.is_active" type="checkbox" class="h-4 w-4 rounded" />
                <span>Karyawan Aktif</span>
              </label>
            </div>
            <div class="flex gap-2">
              <button type="button" class="btn-outline h-9 text-xs" @click="empFormOpen = false">Batal</button>
              <button type="submit" :disabled="savingEmp" class="btn-primary h-9 text-xs">
                {{ savingEmp ? 'Menyimpan...' : 'Simpan Karyawan' }}
              </button>
            </div>
          </div>
        </form>
      </div>

      <!-- Employee Table -->
      <div class="rounded-xl border border-border bg-card shadow-card overflow-hidden">
        <div class="overflow-x-auto">
          <table class="data-table w-full min-w-[760px]">
            <thead>
              <tr class="border-b border-border bg-muted/50 text-left">
                <th class="px-4 py-3">NIP &amp; Nama</th>
                <th class="px-3 py-3">Jabatan / Status</th>
                <th class="px-3 py-3">PTKP</th>
                <th class="px-3 py-3 text-right">Gaji Pokok + Tetap</th>
                <th class="px-3 py-3 text-right">Makan + Transport / Hr</th>
                <th class="px-3 py-3">BPJS</th>
                <th class="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-border/70 text-xs">
              <tr v-for="emp in filteredEmployees" :key="emp.id" class="hover:bg-muted/40">
                <td class="px-4 py-3">
                  <div class="font-semibold text-sm text-foreground">{{ emp.name }}</div>
                  <div class="font-mono text-[11px] text-muted-foreground">{{ emp.employee_code }}</div>
                </td>
                <td class="px-3 py-3">
                  <p class="font-medium text-foreground">{{ emp.position || '-' }}</p>
                  <p class="text-[11px] text-muted-foreground uppercase">{{ emp.employment_status }} · {{ emp.department || 'Umum' }}</p>
                </td>
                <td class="px-3 py-3 font-semibold">{{ emp.ptkp_status }}</td>
                <td class="px-3 py-3 text-right font-mono">
                  Rp {{ formatMoney(Number(emp.basic_salary) + Number(emp.fixed_allowance)) }}
                </td>
                <td class="px-3 py-3 text-right font-mono">
                  Rp {{ formatMoney(Number(emp.meal_allowance) + Number(emp.transport_allowance)) }}
                </td>
                <td class="px-3 py-3">
                  <span v-if="emp.bpjs_kesehatan_enrolled" class="mr-1 rounded bg-emerald-500/12 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Kes</span>
                  <span v-if="emp.bpjs_tk_enrolled" class="rounded bg-blue-500/12 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700 dark:text-blue-300">TK</span>
                </td>
                <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                  <button type="button" class="font-medium text-primary hover:underline" @click="editEmployee(emp)">Ubah</button>
                  <template v-if="confirmDeleteEmpId === emp.id">
                    <button type="button" class="rounded bg-destructive px-2 py-0.5 text-[10px] font-semibold text-white" @click="deleteEmployee(emp.id)">Ya, Hapus</button>
                    <button type="button" class="text-muted-foreground hover:text-foreground" @click="confirmDeleteEmpId = null">Batal</button>
                  </template>
                  <button v-else type="button" class="font-medium text-destructive hover:underline" @click="confirmDeleteEmpId = emp.id">Hapus</button>
                </td>
              </tr>
              <tr v-if="filteredEmployees.length === 0">
                <td colspan="7" class="px-6 py-10 text-center text-muted-foreground">Belum ada data karyawan.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- TAB 3: ATURAN KETENAGAKERJAAN INDONESIA                          -->
    <!-- ================================================================ -->
    <div v-if="activeTab === 'settings'" class="rounded-xl border border-border bg-card p-6 shadow-card">
      <div class="mb-5 border-b border-border pb-4">
        <h2 class="text-base font-semibold text-foreground">Parameter Penggajian Ketenagakerjaan Indonesia</h2>
        <p class="text-xs text-muted-foreground mt-0.5">
          Mengacu pada PP No. 35/2021 (Lembur 1/173), PP No. 64/2020 (BPJS Kesehatan), UU SJSN (JHT/JP/JKK/JKM), dan PP No. 58/2023 (PPh 21 TER).
        </p>
      </div>

      <form @submit.prevent="saveSettings" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium">Nama Perusahaan di Slip Gaji</label>
          <input v-model="settingsForm.company_name" type="text" required class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Pola Kerja Default</label>
          <select v-model="settingsForm.work_pattern" class="input h-9 py-1">
            <option value="5_day">5 Hari Kerja (Senin–Jumat)</option>
            <option value="6_day">6 Hari Kerja (Senin–Sabtu)</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Jam Kerja Wajar / Hari (Jam)</label>
          <input v-model.number="settingsForm.standard_work_hours" type="number" step="0.5" min="1" max="24" class="input h-9" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium">Jam Masuk Standar (C/In)</label>
          <input v-model="settingsForm.standard_check_in" type="time" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Toleransi Terlambat (Menit)</label>
          <input v-model.number="settingsForm.late_tolerance_minutes" type="number" min="0" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Potongan Terlambat / Kejadian (Rp)</label>
          <input v-model.number="settingsForm.late_deduction_per_occurrence" type="number" min="0" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Pembagi Upah Lembur (PP 35/2021)</label>
          <input v-model.number="settingsForm.overtime_divisor" type="number" min="1" class="input h-9" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium">BPJS Kes Karyawan (%)</label>
          <input v-model.number="settingsForm.bpjs_kesehatan_employee_rate" type="number" step="0.01" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">BPJS Kes Perusahaan (%)</label>
          <input v-model.number="settingsForm.bpjs_kesehatan_company_rate" type="number" step="0.01" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Plafon Gaji BPJS Kesehatan (Rp)</label>
          <input v-model.number="settingsForm.bpjs_kesehatan_cap" type="number" min="0" class="input h-9" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Plafon Gaji Jaminan Pensiun (Rp)</label>
          <input v-model.number="settingsForm.bpjs_jp_cap" type="number" min="0" class="input h-9" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium">BPJS JHT Karyawan / Perusahaan (%)</label>
          <div class="grid grid-cols-2 gap-2">
            <input v-model.number="settingsForm.bpjs_jht_employee_rate" type="number" step="0.01" class="input h-9" />
            <input v-model.number="settingsForm.bpjs_jht_company_rate" type="number" step="0.01" class="input h-9" />
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">BPJS JP Karyawan / Perusahaan (%)</label>
          <div class="grid grid-cols-2 gap-2">
            <input v-model.number="settingsForm.bpjs_jp_employee_rate" type="number" step="0.01" class="input h-9" />
            <input v-model.number="settingsForm.bpjs_jp_company_rate" type="number" step="0.01" class="input h-9" />
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">BPJS JKK / JKM Perusahaan (%)</label>
          <div class="grid grid-cols-2 gap-2">
            <input v-model.number="settingsForm.bpjs_jkk_rate" type="number" step="0.01" class="input h-9" />
            <input v-model.number="settingsForm.bpjs_jkm_rate" type="number" step="0.01" class="input h-9" />
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">Kebijakan PPh 21 (TER)</label>
          <select v-model="settingsForm.pph21_borne_by" class="input h-9 py-1">
            <option value="employee">Dipotong dari Karyawan</option>
            <option value="company">Ditanggung Perusahaan</option>
          </select>
        </div>

        <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
          <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
            <input v-model="settingsForm.pph21_enabled" type="checkbox" class="h-4 w-4 rounded" />
            <span>Aktifkan Perhitungan Otomatis PPh 21 Tarif Efektif Rata-Rata (TER PP 58/2023)</span>
          </label>
          <button type="submit" :disabled="savingSettings" class="btn-primary h-9 px-5 text-xs">
            {{ savingSettings ? 'Menyimpan...' : 'Simpan Pengaturan Payroll' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  BanknotesIcon,
  CalendarDaysIcon,
  UsersIcon,
  DocumentCheckIcon,
  PlusIcon,
  ArrowDownTrayIcon,
  ArrowUpTrayIcon,
  ArrowPathIcon,
  CheckCircleIcon,
  DocumentTextIcon,
  XMarkIcon,
  PrinterIcon,
  Cog6ToothIcon,
} from '@heroicons/vue/24/outline'

import api from '../../services/api'
import { uiLocale } from '../../utils/uiText'
import { printVueDocument } from '../../utils/printDocument'
import {
  readMultipleAttendanceFiles,
  mergeParsedAttendanceBatches,
  downloadAttendanceTemplate,
  exportPayrollRecapExcel,
} from '../../utils/attendanceWorkbook'
import PageHeader from '../../components/ui/PageHeader.vue'
import GradientCard from '../../components/ui/GradientCard.vue'

const { locale } = useI18n()

const activeTab = ref('payroll')
const runSubTab = ref('items')
const banner = ref({ type: 'success', message: '' })

const runs = ref([])
const activeRun = ref(null)
const unmatchedNames = ref([])
const projects = ref([])
const bankAccounts = ref([])
const employees = ref([])
const settings = ref({})
const summary = ref({})

const loadingRuns = ref(false)
const savingRun = ref(false)
const savingEmp = ref(false)
const savingPay = ref(false)
const savingSettings = ref(false)

const showNewRunPanel = ref(false)
const isDraggingNewRun = ref(false)
const showPayPanel = ref(false)
const confirmDeleteRunId = ref(null)
const confirmDeleteEmpId = ref(null)

const editingItemId = ref(null)
const itemEditForm = ref({ employee_id: null, bonus_amount: 0, other_deduction: 0, notes: '' })

const selectedSlipItem = ref(null)
const slipPrintRef = ref(null)

const empSearch = ref('')
const empFormOpen = ref(false)

const ptkpOptions = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3']

const tabs = computed(() => [
  { id: 'payroll', label: locale.value === 'id' ? 'Periode & Hitung Gaji' : 'Payroll Runs', icon: BanknotesIcon },
  { id: 'employees', label: locale.value === 'id' ? 'Master Data Karyawan' : 'Employees', icon: UsersIcon },
  { id: 'settings', label: locale.value === 'id' ? 'Aturan UU Ketenagakerjaan & PPh 21' : 'Labor & Tax Rules', icon: Cog6ToothIcon },
])

const todayIso = new Date().toISOString().slice(0, 10)
const newRunForm = ref({
  title: '',
  period_start: todayIso.slice(0, 7) + '-01',
  period_end: todayIso,
  work_pattern: '5_day',
  working_days_count: 21,
  pph21_borne_by: 'employee',
  project_investment_id: null,
})
const newRunUpload = ref({ filename: '', files: [], rows: [], employees: [], periodStart: '', periodEnd: '', error: '' })

const quickRegForm = ref({
  open: false,
  name: '',
  position: 'Teknisi / Staff',
  ptkp_status: 'TK/0',
  basic_salary: 5000000,
  fixed_allowance: 500000,
  meal_allowance: 35000,
  transport_allowance: 35000,
  onsite_allowance: 50000,
})

const payForm = ref({
  pay_date: todayIso,
  record_as_expense: false,
  bank_account_id: null,
  payment_method: 'transfer',
})

const empForm = ref({})
const settingsForm = ref({})

const filteredEmployees = computed(() => {
  const q = empSearch.value.trim().toLowerCase()
  if (!q) return employees.value
  return employees.value.filter((e) =>
    `${e.name} ${e.employee_code} ${e.department || ''} ${e.position || ''}`.toLowerCase().includes(q)
  )
})

const formatMoney = (val) => Number(val || 0).toLocaleString(uiLocale(), { maximumFractionDigits: 0 })

const runStatusBadge = (status) => {
  if (status === 'paid') return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
  if (status === 'finalized') return 'bg-blue-500/15 text-blue-700 dark:text-blue-300'
  return 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
}

const runStatusLabel = (status) => {
  if (status === 'paid') return 'Dibayar'
  if (status === 'finalized') return 'Final'
  return 'Draft'
}

const attendanceStatusBadge = (status) => {
  if (status === 'present') return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
  if (status === 'absent') return 'bg-red-500/15 text-red-700 dark:text-red-300'
  if (status === 'off' || status === 'holiday') return 'bg-muted text-muted-foreground'
  return 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
}

const showSuccess = (message) => {
  banner.value = { type: 'success', message }
}
const showError = (message) => {
  banner.value = { type: 'error', message }
}

const loadInitialData = async () => {
  loadingRuns.value = true
  try {
    const [runsRes, empRes] = await Promise.all([api.get('/payroll/runs'), api.get('/employees')])
    runs.value = runsRes.data?.runs || []
    projects.value = runsRes.data?.projects || []
    bankAccounts.value = runsRes.data?.bank_accounts || []
    settings.value = runsRes.data?.settings || {}
    settingsForm.value = { ...settings.value }
    summary.value = runsRes.data?.summary || {}
    employees.value = empRes.data || []

    if (runs.value.length > 0 && !activeRun.value) {
      await selectRun(runs.value[0].id)
    } else if (activeRun.value) {
      await selectRun(activeRun.value.id)
    }
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal memuat data penggajian.')
  } finally {
    loadingRuns.value = false
  }
}

const selectRun = async (runId) => {
  try {
    const res = await api.get(`/payroll/runs/${runId}`)
    activeRun.value = res.data?.run || null
    unmatchedNames.value = res.data?.unmatched_names || []
    confirmDeleteRunId.value = null
    showPayPanel.value = false
    editingItemId.value = null
    selectedSlipItem.value = null
    quickRegForm.value.open = false
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal memuat detail penggajian.')
  }
}

const openNewRunPanel = () => {
  activeTab.value = 'payroll'
  newRunForm.value = {
    title: `Penggajian ${new Date().toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}`,
    period_start: todayIso.slice(0, 7) + '-01',
    period_end: todayIso,
    work_pattern: settings.value.work_pattern || '5_day',
    working_days_count: settings.value.default_working_days || 21,
    pph21_borne_by: settings.value.pph21_borne_by || 'employee',
    project_investment_id: null,
  }
  newRunUpload.value = { filename: '', files: [], rows: [], employees: [], periodStart: '', periodEnd: '', error: '' }
  showNewRunPanel.value = true
}

const syncMergedNewRunUpload = (fileEntries, errorMessage = '') => {
  if (fileEntries.length === 0) {
    newRunUpload.value = { filename: '', files: [], rows: [], employees: [], periodStart: '', periodEnd: '', error: errorMessage }
    return
  }
  const merged = mergeParsedAttendanceBatches(fileEntries)
  const label =
    fileEntries.length === 1
      ? fileEntries[0].name
      : `${fileEntries.length} file: ${fileEntries.map((f) => f.name).join(', ')}`
  newRunUpload.value = {
    filename: label.length > 250 ? label.slice(0, 247) + '...' : label,
    files: fileEntries,
    rows: merged.rows,
    employees: merged.meta.employees,
    periodStart: merged.meta.periodStart,
    periodEnd: merged.meta.periodEnd,
    error: errorMessage,
  }
  if (merged.meta.periodStart) newRunForm.value.period_start = merged.meta.periodStart
  if (merged.meta.periodEnd) newRunForm.value.period_end = merged.meta.periodEnd
}

const appendNewRunFiles = async (fileList) => {
  if (!fileList || fileList.length === 0) return
  newRunUpload.value.error = ''
  try {
    const parsed = await readMultipleAttendanceFiles(fileList, {
      workPattern: newRunForm.value.work_pattern,
      standardWorkHours: settings.value.standard_work_hours || 9,
      standardCheckIn: settings.value.standard_check_in || '09:00',
      lateTolerance: settings.value.late_tolerance_minutes || 15,
      fallbackPeriodStart: newRunForm.value.period_start,
    })
    const existingByName = new Map(newRunUpload.value.files.map((f) => [f.name, f]))
    parsed.files.forEach((f) => existingByName.set(f.name, f))
    syncMergedNewRunUpload(
      Array.from(existingByName.values()),
      parsed.warnings.length ? parsed.warnings.join('\n') : ''
    )
  } catch (err) {
    newRunUpload.value.error = err.message
  }
}

const handleNewRunExcelSelect = async (event) => {
  const files = Array.from(event.target.files || [])
  event.target.value = ''
  await appendNewRunFiles(files)
}

const handleDropNewRunFiles = async (event) => {
  isDraggingNewRun.value = false
  const files = Array.from(event.dataTransfer?.files || [])
  await appendNewRunFiles(files)
}

const removeNewRunFile = (idx) => {
  const next = newRunUpload.value.files.filter((_, i) => i !== idx)
  syncMergedNewRunUpload(next)
}

const clearNewRunFiles = () => {
  syncMergedNewRunUpload([])
}

const createPayrollRun = async () => {
  savingRun.value = true
  try {
    const payload = {
      ...newRunForm.value,
      source_filename: newRunUpload.value.filename || null,
      attendance_rows: newRunUpload.value.rows.length ? newRunUpload.value.rows : undefined,
    }
    const res = await api.post('/payroll/runs', payload)
    showNewRunPanel.value = false
    showSuccess('Periode penggajian berhasil dibuat & dihitung otomatis.')
    await loadInitialData()
    if (res.data?.run?.id) {
      await selectRun(res.data.run.id)
    }
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal membuat periode penggajian.')
  } finally {
    savingRun.value = false
  }
}

const handleUploadIntoActiveRun = async (event, replaceExisting = false) => {
  const files = Array.from(event.target.files || [])
  event.target.value = ''
  if (!files.length || !activeRun.value) return
  try {
    const parsed = await readMultipleAttendanceFiles(files, {
      workPattern: activeRun.value.work_pattern,
      standardWorkHours: activeRun.value.standard_work_hours || 9,
      standardCheckIn: activeRun.value.standard_check_in || '09:00',
      lateTolerance: activeRun.value.late_tolerance_minutes || 15,
      fallbackPeriodStart: activeRun.value.period_start,
    })
    const fileLabel = parsed.files.map((f) => f.name).join(', ')
    const res = await api.post(`/payroll/runs/${activeRun.value.id}/import-attendance`, {
      source_filename: fileLabel.length > 250 ? fileLabel.slice(0, 247) + '...' : fileLabel,
      replace_existing: replaceExisting,
      attendance_rows: parsed.rows,
    })
    activeRun.value = res.data.run
    unmatchedNames.value = res.data.unmatched_names || []
    const warnSuffix = parsed.warnings.length ? ` (${parsed.warnings.length} file dilewati: ${parsed.warnings.join('; ')})` : ''
    showSuccess(`${parsed.rows.length} baris absensi dari ${parsed.files.length} file berhasil diimpor.${warnSuffix}`)
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || err.message || 'Gagal mengimpor file absensi.')
  }
}

const recalculateActiveRun = async () => {
  if (!activeRun.value) return
  try {
    const res = await api.post(`/payroll/runs/${activeRun.value.id}/recalculate`)
    activeRun.value = res.data.run
    unmatchedNames.value = res.data.unmatched_names || []
    showSuccess('Perhitungan gaji, lembur, BPJS, dan PPh 21 diperbarui.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menghitung ulang penggajian.')
  }
}

const openQuickRegister = (name) => {
  quickRegForm.value = {
    open: true,
    name,
    position: 'Teknisi / Staff',
    ptkp_status: 'TK/0',
    basic_salary: 5000000,
    fixed_allowance: 500000,
    meal_allowance: 35000,
    transport_allowance: 35000,
    onsite_allowance: 50000,
  }
}

const submitQuickRegister = async () => {
  if (!activeRun.value) return
  try {
    const res = await api.post(`/employees/quick-register/${activeRun.value.id}`, quickRegForm.value)
    quickRegForm.value.open = false
    showSuccess(`Karyawan "${quickRegForm.value.name}" didaftarkan dan gaji langsung dihitung.`)
    await loadInitialData()
    if (res.data?.run?.id) {
      await selectRun(res.data.run.id)
    }
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal mendaftarkan karyawan.')
  }
}

const toggleEditItem = (item) => {
  if (editingItemId.value === item.id) {
    editingItemId.value = null
    return
  }
  editingItemId.value = item.id
  itemEditForm.value = {
    employee_id: item.employee_id || null,
    bonus_amount: Number(item.bonus_amount || 0),
    other_deduction: Number(item.other_deduction || 0),
    notes: item.notes || '',
  }
}

const saveItemAdjustment = async (item) => {
  try {
    const res = await api.put(`/payroll/items/${item.id}`, itemEditForm.value)
    activeRun.value = res.data.run
    unmatchedNames.value = res.data.unmatched_names || []
    editingItemId.value = null
    showSuccess('Penyesuaian gaji disimpan & total dihitung ulang.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menyimpan penyesuaian gaji.')
  }
}

const finalizeActiveRun = async () => {
  try {
    const res = await api.post(`/payroll/runs/${activeRun.value.id}/finalize`)
    activeRun.value = res.data.run
    showSuccess('Periode penggajian berhasil difinalisasi.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal memfinalisasi periode.')
  }
}

const reopenActiveRun = async () => {
  try {
    const res = await api.post(`/payroll/runs/${activeRun.value.id}/reopen`)
    activeRun.value = res.data.run
    showSuccess('Periode penggajian dibuka kembali ke status Draft.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal membuka kembali periode.')
  }
}

const openPayPanel = () => {
  payForm.value = {
    pay_date: activeRun.value?.pay_date || todayIso,
    record_as_expense: false,
    bank_account_id: bankAccounts.value[0]?.id || null,
    payment_method: 'transfer',
  }
  showPayPanel.value = true
}

const submitPayRun = async () => {
  savingPay.value = true
  try {
    const res = await api.post(`/payroll/runs/${activeRun.value.id}/pay`, payForm.value)
    activeRun.value = res.data.run
    showPayPanel.value = false
    showSuccess('Penggajian berhasil ditandai lunas / dibayar.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal memproses pembayaran gaji.')
  } finally {
    savingPay.value = false
  }
}

const deleteActiveRun = async () => {
  try {
    await api.delete(`/payroll/runs/${activeRun.value.id}`)
    activeRun.value = null
    confirmDeleteRunId.value = null
    showSuccess('Periode penggajian dihapus.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menghapus periode.')
  }
}

const handleDownloadTemplate = () => {
  downloadAttendanceTemplate({
    employees: employees.value.filter((e) => e.is_active),
    periodStart: newRunForm.value.period_start,
    periodEnd: newRunForm.value.period_end,
    standardHours: settings.value.standard_work_hours || 9,
  })
}

const exportRecap = () => {
  if (activeRun.value) {
    exportPayrollRecapExcel(activeRun.value)
  }
}

const printSelectedSlip = async () => {
  if (!slipPrintRef.value || !selectedSlipItem.value) return
  const printWindow = window.open('', '_blank', 'width=900,height=720')
  if (!printWindow) {
    window.print()
    return
  }
  await printVueDocument(slipPrintRef.value, {
    printWindow,
    title: `Slip Gaji - ${selectedSlipItem.value.employee_name}`,
    pageSize: 'A4',
    margin: '12mm',
  })
}

// Employee Master CRUD
const openNewEmployee = () => {
  empForm.value = {
    name: '',
    employee_code: '',
    department: 'Operasional',
    position: 'Teknisi',
    employment_status: 'pkwtt',
    ptkp_status: 'TK/0',
    npwp: '',
    project_investment_id: null,
    basic_salary: 5000000,
    fixed_allowance: 500000,
    meal_allowance: 35000,
    transport_allowance: 35000,
    onsite_allowance: 50000,
    other_allowance: 0,
    bank_name: '',
    bank_account_number: '',
    bpjs_kesehatan_enrolled: true,
    bpjs_tk_enrolled: true,
    is_active: true,
  }
  empFormOpen.value = true
}

const editEmployee = (emp) => {
  empForm.value = { ...emp }
  empFormOpen.value = true
}

const saveEmployee = async () => {
  savingEmp.value = true
  try {
    if (empForm.value.id) {
      await api.put(`/employees/${empForm.value.id}`, empForm.value)
      showSuccess('Data karyawan berhasil diperbarui.')
    } else {
      await api.post('/employees', empForm.value)
      showSuccess('Karyawan baru berhasil ditambahkan.')
    }
    empFormOpen.value = false
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menyimpan data karyawan.')
  } finally {
    savingEmp.value = false
  }
}

const deleteEmployee = async (id) => {
  try {
    await api.delete(`/employees/${id}`)
    confirmDeleteEmpId.value = null
    showSuccess('Data karyawan berhasil dihapus.')
    await loadInitialData()
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menghapus data karyawan.')
  }
}

const saveSettings = async () => {
  savingSettings.value = true
  try {
    const res = await api.put('/payroll/settings', settingsForm.value)
    settings.value = res.data
    settingsForm.value = { ...res.data }
    showSuccess('Pengaturan ketenagakerjaan & PPh 21 berhasil disimpan.')
  } catch (err) {
    showError(err.response?.data?.message || 'Gagal menyimpan pengaturan payroll.')
  } finally {
    savingSettings.value = false
  }
}

onMounted(() => {
  loadInitialData()
})
</script>
