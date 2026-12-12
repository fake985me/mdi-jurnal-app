import {
  Squares2X2Icon,
  CalendarDaysIcon,
  ViewColumnsIcon,
  GlobeAltIcon,
  ShoppingCartIcon,
  ShoppingBagIcon,
  UsersIcon,
  UserGroupIcon,
  BuildingStorefrontIcon,
  TruckIcon,
  BriefcaseIcon,
  WrenchScrewdriverIcon,
  CubeIcon,
  TagIcon,
  ClockIcon,
  ArchiveBoxIcon,
  BuildingOffice2Icon,
  ArrowsRightLeftIcon,
  ComputerDesktopIcon,
  ShieldCheckIcon,
  DocumentDuplicateIcon,
  HandRaisedIcon,
  ArrowPathRoundedSquareIcon,
  BanknotesIcon,
  ReceiptPercentIcon,
  TableCellsIcon,
  CreditCardIcon,
  CalculatorIcon,
  DocumentTextIcon,
  Cog6ToothIcon,
  UserCircleIcon,
} from '@heroicons/vue/24/outline'

export function buildAdminNavigation(t) {
  const safeT = (key, fallback) => {
    const val = t(key)
    return val && val !== key ? val : fallback
  }

  return [
    {
      label: safeT('nav.mainNavigation', 'Dashboard'),
      items: [
        {
          name: safeT('nav.dashboard', 'Dashboard'),
          to: '/dashboard',
          exact: true,
          icon: Squares2X2Icon,
          roles: ['admin', 'staff', 'viewer'],
          keywords: 'overview ringkasan home statistik kpi',
        },
        {
          name: safeT('nav.calendar', 'Kalender Jadwal'),
          to: '/dashboard/calendar',
          icon: CalendarDaysIcon,
          badge: 'App',
          roles: ['admin', 'staff', 'viewer'],
          keywords: 'calendar jadwal agenda deadline proyek pengiriman',
        },
        {
          name: safeT('nav.kanban', 'Kanban Tugas'),
          to: '/dashboard/kanban',
          icon: ViewColumnsIcon,
          badge: 'App',
          roles: ['admin', 'staff'],
          keywords: 'kanban board task tugas proyek todo progress',
        },
        {
          name: safeT('nav.payroll', 'Penggajian & Absensi'),
          to: '/dashboard/payroll',
          icon: BanknotesIcon,
          badge: 'HR',
          roles: ['admin', 'staff'],
          keywords: 'payroll gaji penggajian absen format absen lembur bpjs pph21 slip karyawan',
        },
        {
          name: safeT('nav.home', 'Website Publik'),
          to: '/',
          exact: true,
          icon: GlobeAltIcon,
          roles: ['admin', 'staff', 'viewer'],
          keywords: 'landing website depan beranda',
        },
      ],
    },
    {
      label: safeT('nav.transactions', 'Transaksi'),
      items: [
        {
          name: safeT('nav.sales', 'Penjualan'),
          to: '/dashboard/sales',
          icon: ShoppingCartIcon,
          roles: ['admin', 'staff'],
          keywords: 'sales penjualan invoice faktur',
        },
        {
          name: safeT('nav.purchases', 'Pembelian'),
          to: '/dashboard/purchases',
          icon: ShoppingBagIcon,
          roles: ['admin', 'staff'],
          keywords: 'purchases pembelian po vendor',
        },
        {
          name: safeT('nav.customers', 'Pelanggan'),
          to: '/dashboard/customers',
          icon: UserGroupIcon,
          roles: ['admin', 'staff'],
          keywords: 'customers pelanggan klien',
        },
        {
          name: safeT('nav.suppliers', 'Pemasok'),
          to: '/dashboard/suppliers',
          icon: BuildingStorefrontIcon,
          roles: ['admin', 'staff'],
          keywords: 'suppliers pemasok vendor',
        },
        {
          name: safeT('nav.salesPeople', 'Tim Sales'),
          to: '/dashboard/sales-people',
          icon: UsersIcon,
          roles: ['admin', 'staff'],
          keywords: 'salesperson tim marketing',
        },
      ],
    },
    {
      label: safeT('nav.projects', 'Proyek & Pengiriman'),
      items: [
        {
          name: safeT('projectsPage.title', 'Manajemen Proyek'),
          to: '/dashboard/projects',
          icon: BriefcaseIcon,
          roles: ['admin', 'staff'],
          keywords: 'projects proyek investasi instalasi rab',
        },
        // {
        //   name: safeT('nav.msaProject', 'Proyek MSA'),
        //   to: '/dashboard/msa-projects',
        //   icon: WrenchScrewdriverIcon,
        //   roles: ['admin', 'staff'],
        //   keywords: 'msa maintenance service kontrak',
        // },
        {
          name: safeT('nav.deliveries', 'Pengiriman'),
          to: '/dashboard/deliveries',
          icon: TruckIcon,
          roles: ['admin', 'staff'],
          keywords: 'deliveries surat jalan ekspedisi serial number',
        },
      ],
    },
    {
      label: safeT('nav.products', 'Katalog & Produk'),
      items: [
        {
          name: safeT('nav.productList', 'Daftar Produk'),
          to: '/dashboard/products',
          icon: CubeIcon,
          roles: ['admin', 'staff'],
          keywords: 'products katalog barang sku',
        },
        // {
        //   name: safeT('pageTitles.Categories', 'Kategori & Subkategori'),
        //   to: '/dashboard/categories',
        //   icon: TagIcon,
        //   roles: ['admin', 'staff'],
        //   keywords: 'categories subcategories kategori subkategori',
        // },
        {
          name: safeT('nav.history', 'Riwayat Stok'),
          to: '/dashboard/history',
          icon: ClockIcon,
          roles: ['admin', 'staff'],
          keywords: 'history histori mutasi log',
        },
      ],
    },
    {
      label: safeT('nav.inventory', 'Inventaris & Gudang'),
      items: [
        {
          name: safeT('nav.stocksOverview', 'Ringkasan Stok'),
          to: '/dashboard/stock',
          icon: ArchiveBoxIcon,
          roles: ['admin', 'staff'],
          keywords: 'stock stok persediaan minimum',
        },
        {
          name: safeT('nav.warehouses', 'Gudang'),
          to: '/dashboard/warehouses',
          icon: BuildingOffice2Icon,
          roles: ['admin', 'staff'],
          keywords: 'warehouses gudang lokasi rak',
        },
        {
          name: safeT('nav.stockTransfers', 'Transfer Stok'),
          to: '/dashboard/stock-transfers',
          icon: ArrowsRightLeftIcon,
          roles: ['admin', 'staff'],
          keywords: 'stock transfers pindah gudang mutasi',
        },
        {
          name: safeT('nav.assetManagement', 'Manajemen Aset'),
          to: '/dashboard/assets',
          icon: ComputerDesktopIcon,
          roles: ['admin', 'staff'],
          keywords: 'assets aset kantor depresiasi',
        },
      ],
    },
    {
      label: safeT('nav.services', 'Layanan & Garansi'),
      items: [
        {
          name: safeT('nav.warranties', 'Garansi Produk'),
          to: '/dashboard/warranties',
          icon: ShieldCheckIcon,
          roles: ['admin', 'staff'],
          keywords: 'warranties garansi sn klaim',
        },
        {
          name: safeT('nav.warrantiesCopy', 'Arsip Garansi'),
          to: '/dashboard/warranties-copy',
          icon: DocumentDuplicateIcon,
          roles: ['admin', 'staff'],
          keywords: 'warranties copy arsip serial',
        },
        {
          name: safeT('nav.lendings', 'Peminjaman Barang'),
          to: '/dashboard/lendings',
          icon: HandRaisedIcon,
          roles: ['admin', 'staff'],
          keywords: 'lendings pinjam demo poc',
        },
        {
          name: safeT('nav.rmaManagement', 'Manajemen RMA'),
          to: '/dashboard/rmas',
          icon: ArrowPathRoundedSquareIcon,
          roles: ['admin', 'staff'],
          keywords: 'rma retur perbaikan klaim',
        },
      ],
    },
    {
      label: safeT('nav.accounting', 'Akuntansi & Keuangan'),
      items: [
        {
          name: safeT('nav.accounts', 'Daftar Akun (COA)'),
          to: '/dashboard/accounting',
          exact: true,
          icon: BanknotesIcon,
          roles: ['admin', 'staff'],
          keywords: 'accounting akun coa jurnal',
        },
        {
          name: safeT('expenses.title', 'Pengeluaran / Biaya'),
          to: '/dashboard/expenses',
          icon: ReceiptPercentIcon,
          roles: ['admin', 'staff'],
          keywords: 'expenses pengeluaran biaya operasional',
        },
        {
          name: safeT('nav.accountingTransactions', 'Jurnal Transaksi'),
          to: '/dashboard/accounting/transactions',
          icon: TableCellsIcon,
          roles: ['admin', 'staff'],
          keywords: 'jurnal buku besar ledger transaksi',
        },
        {
          name: safeT('nav.bankAccounts', 'Rekening Bank'),
          to: '/dashboard/bank-accounts',
          icon: CreditCardIcon,
          roles: ['admin', 'staff'],
          keywords: 'bank accounts rekening kas',
        },
        {
          name: safeT('nav.taxRates', 'Tarif Pajak'),
          to: '/dashboard/tax-rates',
          icon: CalculatorIcon,
          roles: ['admin', 'staff'],
          keywords: 'tax rates ppn pph pajak',
        },
      ],
    },
    {
      label: safeT('nav.cms', 'CMS Website'),
      items: [
        {
          name: safeT('nav.websiteContent', 'Konten Website'),
          to: '/dashboard/cms/website-content',
          icon: DocumentTextIcon,
          roles: ['admin'],
          keywords: 'cms halaman produk publik carousel kontak',
        },
        {
          name: safeT('nav.siteSettings', 'Pengaturan Situs'),
          to: '/dashboard/cms/settings',
          icon: Cog6ToothIcon,
          roles: ['admin'],
          keywords: 'settings pengaturan konfigurasi situs',
        },
      ],
    },
    {
      label: safeT('nav.administration', 'Administrasi'),
      items: [
        {
          name: safeT('nav.userManagement', 'Manajemen Pengguna'),
          to: '/dashboard/users',
          icon: UserCircleIcon,
          roles: ['admin'],
          superAdminOnly: true,
          keywords: 'users pengguna akses role superadmin',
        },
      ],
    },
  ]
}

export function filterNavigationByRole(sections, { isSuperAdmin = false, userRole = 'admin' } = {}) {
  return sections
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => {
        if (item.superAdminOnly && !isSuperAdmin) return false
        if (isSuperAdmin) return true
        return item.roles?.includes(userRole)
      }),
    }))
    .filter((section) => section.items.length > 0)
}
