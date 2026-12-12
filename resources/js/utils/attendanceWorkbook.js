import * as XLSX from 'xlsx'

const MAX_FILE_SIZE = 20 * 1024 * 1024 // 20 MB

const normText = (val) => String(val ?? '').replace(/\s+/g, ' ').trim()
const normKey = (val) => normText(val).toLowerCase()
const pad2 = (n) => String(n).padStart(2, '0')

function normalizeTimeValue(val) {
  if (val === null || val === undefined || val === '') return ''
  if (typeof val === 'number' && Number.isFinite(val)) {
    const frac = val >= 1 ? val % 1 : val
    if (frac <= 0 && val === 0) return ''
    const totalMinutes = Math.round(frac * 24 * 60)
    const hours = Math.floor(totalMinutes / 60) % 24
    const mins = totalMinutes % 60
    return `${pad2(hours)}:${pad2(mins)}`
  }
  if (val instanceof Date && !Number.isNaN(val.getTime())) {
    return `${pad2(val.getHours())}:${pad2(val.getMinutes())}`
  }
  const text = normText(val).replace('.', ':')
  const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/)
  if (match) {
    const h = Number(match[1])
    const m = Number(match[2])
    if (h >= 0 && h <= 23 && m >= 0 && m <= 59) {
      return `${pad2(h)}:${pad2(m)}`
    }
  }
  return ''
}

function durationFractionToHours(val) {
  if (val === null || val === undefined || val === '') return null
  if (typeof val === 'number' && Number.isFinite(val)) {
    // In Format Absen.xlsx, 0.375 = 9 hours (9/24), 0.379166 = 9.10 hours
    if (val < 0) return 0
    if (val <= 1.5) {
      return Math.round(val * 24 * 100) / 100
    }
    // Otherwise assume already expressed in hours
    return Math.round(val * 100) / 100
  }
  const text = normText(val).replace('.', ':')
  const match = text.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/)
  if (match) {
    const h = Number(match[1])
    const m = Number(match[2])
    const s = Number(match[3] || 0)
    return Math.round((h + m / 60 + s / 3600) * 100) / 100
  }
  const num = Number(text.replace(',', '.'))
  return Number.isFinite(num) ? Math.round(num * 100) / 100 : null
}

const MONTHS_MAP = {
  jan: 1, januari: 1, january: 1,
  feb: 2, februari: 2, february: 2,
  mar: 3, maret: 3, march: 3,
  apr: 4, april: 4,
  mei: 5, may: 5,
  jun: 6, juni: 6, june: 6,
  jul: 7, juli: 7, july: 7,
  agu: 8, ags: 8, agustus: 8, aug: 8, august: 8,
  sep: 9, sept: 9, september: 9,
  okt: 10, oct: 10, oktober: 10, october: 10,
  nov: 11, nop: 11, november: 11,
  des: 12, dec: 12, desember: 12, december: 12,
}

function normalizeExcelDate(val, fallbackYearMonth = '') {
  if (val === null || val === undefined || val === '') return ''
  if (val instanceof Date && !Number.isNaN(val.getTime())) {
    return `${val.getFullYear()}-${pad2(val.getMonth() + 1)}-${pad2(val.getDate())}`
  }
  if (typeof val === 'number' && Number.isFinite(val)) {
    if (val > 20000) {
      const parsed = XLSX.SSF.parse_date_code(val)
      if (parsed && parsed.y && parsed.m && parsed.d) {
        return `${parsed.y}-${pad2(parsed.m)}-${pad2(parsed.d)}`
      }
    }
    if (val >= 1 && val <= 31 && fallbackYearMonth) {
      return `${fallbackYearMonth}-${pad2(Math.trunc(val))}`
    }
  }
  const text = normText(val)
  const iso = text.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})/)
  if (iso) {
    return `${iso[1]}-${pad2(Number(iso[2]))}-${pad2(Number(iso[3]))}`
  }
  const dmy = text.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{2,4})$/)
  if (dmy) {
    const rawYear = Number(dmy[3])
    const fullYear = rawYear < 100 ? 2000 + rawYear : rawYear
    return `${fullYear}-${pad2(Number(dmy[2]))}-${pad2(Number(dmy[1]))}`
  }
  // e.g. "21 Aug 2026" or "21-Agu-26"
  const named = text.match(/(\d{1,2})[\s\-/]+([a-zA-Z]+)[\s\-/,]+(\d{2,4})/)
  if (named && MONTHS_MAP[named[2].toLowerCase()]) {
    const rawYear = Number(named[3])
    const fullYear = rawYear < 100 ? 2000 + rawYear : rawYear
    return `${fullYear}-${pad2(MONTHS_MAP[named[2].toLowerCase()])}-${pad2(Number(named[1]))}`
  }
  if (/^\d{1,2}$/.test(text) && fallbackYearMonth) {
    const d = Number(text)
    if (d >= 1 && d <= 31) return `${fallbackYearMonth}-${pad2(d)}`
  }
  return ''
}

function detectColumnMap(matrix) {
  // Scan top 25 rows to locate the header band matching Format Absen.xlsx
  for (let r = 0; r < Math.min(matrix.length, 25); r++) {
    const row = matrix[r] || []
    const nextRow = matrix[r + 1] || []
    const combinedCols = {}

    const maxCols = Math.max(row.length, nextRow.length)
    for (let c = 0; c < maxCols; c++) {
      const top = normKey(row[c]).replace(/\.$/, '')
      const sub = normKey(nextRow[c]).replace(/\.$/, '')
      combinedCols[c] = { top, sub }
    }

    const findCol = (predicates) => {
      for (const [colStr, { top, sub }] of Object.entries(combinedCols)) {
        for (const p of predicates) {
          if (p(top) || p(sub)) return Number(colStr)
        }
      }
      return -1
    }

    const colName = findCol([(v) => ['nama', 'nama karyawan', 'nama pegawai', 'nama lengkap', 'employee', 'employee name', 'name', 'pegawai', 'karyawan'].includes(v)])
    const colDate = findCol([(v) => ['tgl', 'tanggal', 'date', 'hari/tgl'].includes(v)])
    const colCheckIn = findCol([(v) => ['c/in', 'c-in', 'checkin', 'check in', 'check-in', 'jam masuk', 'masuk', 'in'].includes(v)])
    const colCheckOut = findCol([(v) => ['c/out', 'c-out', 'checkout', 'check out', 'check-out', 'jam pulang', 'pulang', 'keluar', 'out'].includes(v)])

    if (colName !== -1 && (colDate !== -1 || colCheckIn !== -1)) {
      const colNo = findCol([(v) => v === 'no' || v === 'no.'])
      const colDay = findCol([(v) => v === 'hari' || v === 'day'])
      const colStdHours = findCol([(v) => v.includes('jam kerja wajar') || v.includes('jam wajar') || v === 'standard hours'])
      const colActualHours = findCol([(v) => v.includes('realisasi jam kerja') || v.includes('realisasi') || v === 'actual hours'])
      const colOvertime = findCol([(v) => v === 'overtime' || v === 'lembur'])
      const colNotes = findCol([(v) => v === 'keterangan' || v === 'notes' || v === 'status'])
      const colJobDesc = findCol([(v) => v.includes('uraian pekerjaan') || v.includes('uraian') || v === 'job description'])
      const colConfirmed = findCol([(v) => v.includes('ceklis konfirmasi') || v.includes('konfirmasi') || v === 'confirmed'])
      const colWorkMode = findCol([(v) => v.includes('on site') || v.includes('onsite') || v.includes('remote') || v === 'lokasi kerja'])

      // Determine where data rows begin (skip sub-header row if present)
      const hasSubHeaders = nextRow.some((v) => ['tgl', 'hari', 'c/in', 'c/out'].includes(normKey(v)))
      return {
        dataStartRow: r + (hasSubHeaders ? 2 : 1),
        colNo,
        colName,
        colDate,
        colDay,
        colCheckIn,
        colCheckOut,
        colStdHours,
        colActualHours,
        colOvertime,
        colNotes,
        colJobDesc,
        colConfirmed,
        colWorkMode,
      }
    }
  }
  return null
}

function normalizeWorkMode(rawMode, rawNotes = '') {
  const combined = `${normKey(rawMode)} ${normKey(rawNotes)}`
  if (combined.includes('on site') || combined.includes('onsite') || combined.includes('lapangan') || combined.includes('site')) {
    return 'onsite'
  }
  if (combined.includes('remote') || combined.includes('wfh') || combined.includes('daring')) {
    return 'remote'
  }
  return 'office'
}

function computeHoursFromTimes(checkIn, checkOut) {
  if (!checkIn || !checkOut) return 0
  const [ih, im] = checkIn.split(':').map(Number)
  const [oh, om] = checkOut.split(':').map(Number)
  if ([ih, im, oh, om].some((n) => Number.isNaN(n))) return 0
  let inMin = ih * 60 + im
  let outMin = oh * 60 + om
  if (outMin < inMin) outMin += 24 * 60
  return Math.round(((outMin - inMin) / 60) * 100) / 100
}

function inferDayStatus(checkIn, checkOut, notes, workDate, workPattern = '5_day') {
  const lower = normKey(notes)
  if (checkIn || checkOut) return 'present'
  if (lower.includes('sakit')) return 'sick'
  if (lower.includes('cuti')) return 'leave'
  if (lower.includes('izin')) return 'permit'
  if (lower.includes('libur') || lower.includes('merah')) return 'holiday'
  if (lower.includes('off')) return 'off'
  if (workDate) {
    const dt = new Date(`${workDate}T00:00:00`)
    const day = dt.getDay() // 0=Sun, 6=Sat
    if ((workPattern === '6_day' && day === 0) || (workPattern !== '6_day' && (day === 0 || day === 6))) {
      return 'off'
    }
  }
  return 'absent'
}

export function parseAttendanceWorkbook(arrayBuffer, { workPattern = '5_day', standardWorkHours = 9, standardCheckIn = '09:00', lateTolerance = 15, fallbackPeriodStart = '' } = {}) {
  const wb = XLSX.read(arrayBuffer, { type: 'array', cellDates: false })
  const allRows = []
  const errors = []
  const fallbackYM = fallbackPeriodStart && /^\d{4}-\d{2}/.test(fallbackPeriodStart)
    ? fallbackPeriodStart.slice(0, 7)
    : `${new Date().getFullYear()}-${pad2(new Date().getMonth() + 1)}`

  wb.SheetNames.forEach((sheetName) => {
    const ws = wb.Sheets[sheetName]
    if (!ws || !ws['!ref']) return

    // Read full sheet starting from row 0 col 0 (clamp oversized formatted bounds)
    const range = XLSX.utils.decode_range(ws['!ref'])
    range.s.r = 0
    range.s.c = 0
    if (range.e.r > 20000) range.e.r = 20000
    if (range.e.c > 60) range.e.c = 60
    const matrix = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '', range })

    const cols = detectColumnMap(matrix)
    if (!cols) return

    let lastValidName = ''
    for (let r = cols.dataStartRow; r < matrix.length; r++) {
      const row = matrix[r] || []
      if (!row.some((cell) => normText(cell) !== '')) continue

      const rawName = normText(row[cols.colName])
      const rawDate = cols.colDate !== -1 ? row[cols.colDate] : ''
      const workDate = normalizeExcelDate(rawDate, fallbackYM)

      // Skip summary/footer lines such as "Total" when no valid date exists
      if (!workDate) continue

      const employeeName = rawName || lastValidName || (sheetName !== 'Sheet1' ? sheetName : '')
      if (!employeeName) continue
      lastValidName = employeeName

      const checkIn = cols.colCheckIn !== -1 ? normalizeTimeValue(row[cols.colCheckIn]) : ''
      const checkOut = cols.colCheckOut !== -1 ? normalizeTimeValue(row[cols.colCheckOut]) : ''

      let stdHours = cols.colStdHours !== -1 ? durationFractionToHours(row[cols.colStdHours]) : null
      if (stdHours === null || stdHours <= 0) stdHours = Number(standardWorkHours) || 9

      let actualHours = cols.colActualHours !== -1 ? durationFractionToHours(row[cols.colActualHours]) : null
      if ((actualHours === null || actualHours === 0) && checkIn && checkOut) {
        actualHours = computeHoursFromTimes(checkIn, checkOut)
      }
      actualHours = actualHours ?? 0

      const dt = new Date(`${workDate}T00:00:00`)
      const jsDay = dt.getDay() // 0=Sun..6=Sat
      const isWeekend = workPattern === '6_day' ? jsDay === 0 : jsDay === 0 || jsDay === 6

      const notes = cols.colNotes !== -1 ? normText(row[cols.colNotes]) : ''
      const hasLemburNote = normKey(notes).includes('lembur')

      // Lembur hanya dihitung apabila kolom KETERANGAN mengandung kata "lembur"
      let overtimeHours = 0
      if (hasLemburNote) {
        const rawOvertime = cols.colOvertime !== -1 ? durationFractionToHours(row[cols.colOvertime]) : null
        if (rawOvertime !== null && rawOvertime > 0) {
          overtimeHours = rawOvertime
        } else if (actualHours > 0) {
          overtimeHours = isWeekend ? actualHours : Math.max(0, Math.round((actualHours - stdHours) * 100) / 100)
        }
      }

      const jobDescription = cols.colJobDesc !== -1 ? normText(row[cols.colJobDesc]) : ''
      const confirmed = cols.colConfirmed !== -1 ? normText(row[cols.colConfirmed]) : ''
      const rawWorkMode = cols.colWorkMode !== -1 ? normText(row[cols.colWorkMode]) : ''
      const workMode = normalizeWorkMode(rawWorkMode, notes)

      const status = inferDayStatus(checkIn, checkOut, notes, workDate, workPattern)

      // Late calculation against standardCheckIn + tolerance
      let lateMinutes = 0
      if (status === 'present' && !isWeekend && checkIn) {
        const [sh, sm] = String(standardCheckIn || '09:00').split(':').map(Number)
        const [ah, am] = checkIn.split(':').map(Number)
        if (![sh, sm, ah, am].some((n) => Number.isNaN(n))) {
          const diff = ah * 60 + am - (sh * 60 + sm)
          if (diff > Number(lateTolerance || 0)) {
            lateMinutes = diff
          }
        }
      }

      const rowNoRaw = cols.colNo !== -1 ? Number(row[cols.colNo]) : NaN
      const dayNamesId = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']
      const dayName = dayNamesId[jsDay] || ''

      allRows.push({
        row_no: Number.isFinite(rowNoRaw) && rowNoRaw > 0 ? rowNoRaw : allRows.length + 1,
        employee_name: employeeName.slice(0, 255),
        work_date: workDate,
        day_name: dayName,
        check_in: checkIn || null,
        check_out: checkOut || null,
        standard_hours: Math.min(24, Math.max(0, Number(stdHours) || 0)),
        actual_hours: Math.min(24, Math.max(0, Number(actualHours) || 0)),
        overtime_hours: Math.min(24, Math.max(0, Number(overtimeHours) || 0)),
        late_minutes: Math.min(1440, Math.max(0, Math.round(Number(lateMinutes) || 0))),
        status,
        work_mode: workMode,
        notes: notes ? notes.slice(0, 255) : null,
        job_description: jobDescription ? jobDescription.slice(0, 2000) : null,
        confirmed: confirmed ? confirmed.slice(0, 50) : null,
        is_weekend_or_holiday: isWeekend || status === 'holiday',
      })
    }
  })

  if (allRows.length === 0) {
    errors.push('Tidak ditemukan baris absensi valid sesuai Format Absen.xlsx (pastikan terdapat kolom NAMA, TGL, C/In, C/Out).')
  }

  // Detect period date range from uploaded rows
  const sortedDates = allRows.map((r) => r.work_date).filter(Boolean).sort()
  const periodStart = sortedDates[0] || ''
  const periodEnd = sortedDates[sortedDates.length - 1] || ''
  const uniqueEmployees = Array.from(new Set(allRows.map((r) => r.employee_name)))

  return {
    rows: allRows,
    errors,
    meta: {
      rowCount: allRows.length,
      employeeCount: uniqueEmployees.length,
      employees: uniqueEmployees,
      periodStart,
      periodEnd,
    },
  }
}

export async function readAttendanceFile(file, options = {}) {
  if (!file) throw new Error('File absensi belum dipilih.')
  if (file.size > MAX_FILE_SIZE) {
    throw new Error(`Ukuran file "${file.name}" melebihi batas maksimal 20 MB.`)
  }
  const ext = (file.name.split('.').pop() || '').toLowerCase()
  if (!['xlsx', 'xls', 'csv'].includes(ext)) {
    throw new Error(`Format file "${file.name}" harus .xlsx, .xls, atau .csv sesuai Format Absen.xlsx.`)
  }
  const buffer = await file.arrayBuffer()
  const result = parseAttendanceWorkbook(buffer, options)
  if (result.errors.length > 0) {
    throw new Error(`[${file.name}] ${result.errors.join('\n')}`)
  }
  return result
}

export function mergeParsedAttendanceBatches(fileEntries) {
  const dedupedMap = new Map()
  const allEmployees = new Set()
  const dates = []

  fileEntries.forEach((entry) => {
    ;(entry.rows || []).forEach((row) => {
      const key = `${String(row.employee_name || '').trim().toLowerCase()}|${row.work_date}`
      dedupedMap.set(key, row)
    })
  })

  const mergedRows = Array.from(dedupedMap.values())
    .sort((a, b) => `${a.employee_name}|${a.work_date}`.localeCompare(`${b.employee_name}|${b.work_date}`))
    .map((row, idx) => {
      allEmployees.add(row.employee_name)
      if (row.work_date) dates.push(row.work_date)
      return { ...row, row_no: row.row_no || idx + 1 }
    })

  dates.sort()

  return {
    rows: mergedRows,
    meta: {
      fileCount: fileEntries.length,
      rowCount: mergedRows.length,
      employeeCount: allEmployees.size,
      employees: Array.from(allEmployees),
      periodStart: dates[0] || '',
      periodEnd: dates[dates.length - 1] || '',
    },
  }
}

export async function readMultipleAttendanceFiles(fileList, options = {}) {
  const files = Array.from(fileList || []).filter(Boolean)
  if (files.length === 0) {
    throw new Error('Belum ada file Excel absensi yang dipilih.')
  }

  const parsedEntries = []
  const errors = []

  for (const file of files) {
    try {
      const parsed = await readAttendanceFile(file, options)
      parsedEntries.push({
        name: file.name,
        size: file.size,
        rows: parsed.rows,
        meta: parsed.meta,
      })
    } catch (err) {
      errors.push(err.message)
    }
  }

  if (parsedEntries.length === 0) {
    throw new Error(errors.join('\n'))
  }

  const merged = mergeParsedAttendanceBatches(parsedEntries)
  return {
    ...merged,
    files: parsedEntries,
    warnings: errors,
  }
}

function dateToExcelSerial(isoDate) {
  const [y, m, d] = isoDate.split('-').map(Number)
  const utc = Date.UTC(y, m - 1, d)
  const epoch = Date.UTC(1899, 11, 30)
  return Math.round((utc - epoch) / 86400000)
}

export function downloadAttendanceTemplate({
  employees = [],
  periodStart = '',
  periodEnd = '',
  standardHours = 9,
} = {}) {
  const today = new Date()
  const startStr = periodStart || `${today.getFullYear()}-${pad2(today.getMonth() + 1)}-01`
  const endObj = periodEnd ? new Date(`${periodEnd}T00:00:00`) : new Date(today.getFullYear(), today.getMonth(), 14)
  const startObj = new Date(`${startStr}T00:00:00`)

  const dates = []
  const cursor = new Date(startObj)
  let safety = 0
  while (cursor <= endObj && safety < 35) {
    dates.push(`${cursor.getFullYear()}-${pad2(cursor.getMonth() + 1)}-${pad2(cursor.getDate())}`)
    cursor.setDate(cursor.getDate() + 1)
    safety++
  }
  if (dates.length === 0) dates.push(startStr)

  const empNames = employees.length > 0 ? employees.map((e) => e.name) : ['Karyawan 1']
  const stdFraction = (Number(standardHours) || 9) / 24

  const ws = {}
  // Build exact Format Absen.xlsx layout starting at B2:O...
  ws['B2'] = { t: 's', v: 'NO' }
  ws['C2'] = { t: 's', v: 'NAMA' }
  ws['D2'] = { t: 's', v: 'KETENTUAN WAKTU KERJA' }
  ws['I2'] = { t: 's', v: 'Jam Kerja Wajar' }
  ws['J2'] = { t: 's', v: 'Realisasi Jam Kerja' }
  ws['K2'] = { t: 's', v: 'OVERTIME' }
  ws['L2'] = { t: 's', v: 'KETERANGAN' }
  ws['M2'] = { t: 's', v: 'URAIAN PEKERJAAN' }
  ws['N2'] = { t: 's', v: 'CEKLIS KONFIRMASI' }
  ws['O2'] = { t: 's', v: 'ON SITE/ REMOTE' }

  ws['D3'] = { t: 's', v: 'TGL' }
  ws['F3'] = { t: 's', v: 'HARI' }
  ws['G3'] = { t: 's', v: 'C/In' }
  ws['H3'] = { t: 's', v: 'C/Out' }

  ws['!merges'] = [
    { s: { c: 1, r: 1 }, e: { c: 1, r: 2 } },
    { s: { c: 2, r: 1 }, e: { c: 2, r: 2 } },
    { s: { c: 3, r: 1 }, e: { c: 7, r: 1 } },
    { s: { c: 8, r: 1 }, e: { c: 8, r: 2 } },
    { s: { c: 9, r: 1 }, e: { c: 9, r: 2 } },
    { s: { c: 10, r: 1 }, e: { c: 10, r: 2 } },
    { s: { c: 11, r: 1 }, e: { c: 11, r: 2 } },
    { s: { c: 12, r: 1 }, e: { c: 12, r: 2 } },
    { s: { c: 13, r: 1 }, e: { c: 13, r: 2 } },
    { s: { c: 14, r: 1 }, e: { c: 14, r: 2 } },
  ]

  let rowNum = 4
  let seq = 1
  empNames.forEach((empName) => {
    dates.forEach((isoDate, idx) => {
      const serial = dateToExcelSerial(isoDate)
      const jsDay = new Date(`${isoDate}T00:00:00`).getDay()
      const isWeekend = jsDay === 0 || jsDay === 6

      ws[`B${rowNum}`] = { t: 'n', v: seq }
      ws[`C${rowNum}`] = { t: 's', v: empName }
      ws[`D${rowNum}`] = { t: 'n', v: serial, z: 'dd' }
      ws[`E${rowNum}`] = { t: 'n', v: serial, f: `D${rowNum}`, z: 'mmm' }
      ws[`F${rowNum}`] = { t: 'n', v: serial, f: `D${rowNum}`, z: 'ddd' }
      ws[`G${rowNum}`] = idx === 0 && !isWeekend ? { t: 's', v: '09:00' } : { t: 's', v: isWeekend ? '' : '09:00' }
      ws[`H${rowNum}`] = idx === 0 && !isWeekend ? { t: 's', v: '18:30' } : { t: 's', v: isWeekend ? '' : '18:00' }
      ws[`I${rowNum}`] = { t: 'n', v: stdFraction, z: 'h:mm' }
      ws[`J${rowNum}`] = { t: 'n', f: `IF(AND(G${rowNum}<>"",H${rowNum}<>""),TIMEVALUE(H${rowNum})-TIMEVALUE(G${rowNum}),0)`, z: 'hh:mm' }
      ws[`K${rowNum}`] = { t: 'n', f: `IF(ISNUMBER(SEARCH("lembur",L${rowNum})),IF(J${rowNum}>I${rowNum},J${rowNum}-I${rowNum},IF(WEEKDAY(D${rowNum},2)>=6,J${rowNum},0)),0)`, z: 'hh:mm' }
      ws[`L${rowNum}`] = { t: 's', v: isWeekend ? 'Libur Akhir Pekan' : (idx === 0 ? 'Lembur' : '') }
      ws[`M${rowNum}`] = { t: 's', v: '' }
      ws[`N${rowNum}`] = { t: 's', v: '' }
      ws[`O${rowNum}`] = { t: 's', v: isWeekend ? '' : 'On Site' }

      rowNum++
      seq++
    })
  })

  ws['!ref'] = `B2:O${rowNum - 1}`
  ws['!cols'] = [
    { wch: 3 },  // A spacer
    { wch: 5 },  // NO
    { wch: 22 }, // NAMA
    { wch: 5 },  // TGL
    { wch: 6 },  // Bulan
    { wch: 7 },  // HARI
    { wch: 8 },  // C/In
    { wch: 8 },  // C/Out
    { wch: 14 }, // Jam Kerja Wajar
    { wch: 16 }, // Realisasi
    { wch: 11 }, // OVERTIME
    { wch: 20 }, // KETERANGAN
    { wch: 28 }, // URAIAN PEKERJAAN
    { wch: 16 }, // CEKLIS KONFIRMASI
    { wch: 15 }, // ON SITE/ REMOTE
  ]

  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Sheet1')
  XLSX.writeFile(wb, `Format_Absen_Penggajian_${startStr}.xlsx`)
}

export function exportPayrollRecapExcel(run) {
  if (!run || !run.items) return
  const rows = run.items.map((item, idx) => ({
    No: idx + 1,
    Kode: item.employee_code || '-',
    Nama: item.employee_name,
    Jabatan: item.position || '-',
    PTKP: item.ptkp_status,
    TER: item.ter_category,
    Hadir: item.present_days,
    'On Site': item.onsite_days,
    Alpa: item.absent_days,
    'Telat (x)': item.late_count,
    'Lembur Aktual (Jam)': Number(item.overtime_hours),
    'Lembur UU Cipta Kerja (Jam)': Number(item.overtime_converted_hours),
    'Gaji Pokok': Number(item.basic_salary),
    'Tunjangan Tetap': Number(item.fixed_allowance),
    'Tunjangan Makan': Number(item.meal_allowance_total),
    'Tunjangan Transport': Number(item.transport_allowance_total),
    'Tunjangan On-Site': Number(item.onsite_allowance_total),
    'Tunjangan Lain': Number(item.other_allowance),
    'Upah Lembur': Number(item.overtime_pay),
    Bonus: Number(item.bonus_amount),
    'Total Bruto': Number(item.gross_salary),
    'Pot. Absen': Number(item.absence_deduction),
    'Pot. Telat': Number(item.late_deduction),
    'BPJS Kes (1%)': Number(item.bpjs_kesehatan_employee),
    'BPJS JHT (2%)': Number(item.bpjs_jht_employee),
    'BPJS JP (1%)': Number(item.bpjs_jp_employee),
    'PPh 21 (TER)': Number(item.pph21_amount),
    'Potongan Lain': Number(item.other_deduction),
    'Total Potongan': Number(item.total_deductions),
    'Gaji Bersih (Take Home Pay)': Number(item.net_salary),
    'BPJS Perusahaan (Total)': Number(item.total_company_bpjs),
  }))

  const ws = XLSX.utils.json_to_sheet(rows)
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Rekap Penggajian')
  XLSX.writeFile(wb, `${run.payroll_code || 'Payroll'}_Rekap.xlsx`)
}
