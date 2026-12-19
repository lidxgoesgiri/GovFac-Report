// VM backend di Azure tidur (deallocate) setelah 30 menit tanpa trafik API agar hemat kredit, lalu
// dinyalakan lagi oleh fungsi Vercel /api/wake (frontend/api/wake.js). Modul ini dipanggil saat API
// tidak terjangkau: membangunkan VM, menunggu sampai API menjawab, lalu memuat ulang halaman.
import { API_BASE_URL } from '../constants'

const WAKE_URL = '/api/wake'
const POLL_MS = 5000
const GIVE_UP_MS = 4 * 60 * 1000

const listeners = new Set()
let status = 'idle' // idle | waking | failed
let running = null

export function onWakeStatus(listener) {
  listeners.add(listener)
  listener(status)
  return () => listeners.delete(listener)
}

function setStatus(next) {
  status = next
  listeners.forEach(listener => listener(next))
}

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms))

// Jawaban HTTP apa pun berarti API sudah hidup. Mode no-cors cukup untuk itu: fetch baru gagal
// bila server sama sekali tidak terjangkau.
const apiResponds = () => fetch(`${API_BASE_URL}/auth/me`, { mode: 'no-cors', signal: AbortSignal.timeout(5000) })
  .then(() => true, () => false)

// State daya VM, atau null bila /api/wake tidak tersedia (mis. `npm run dev` tanpa Vercel).
const requestWake = () => fetch(WAKE_URL, { method: 'POST' })
  .then(res => (res.ok && res.headers.get('content-type')?.includes('application/json') ? res.json() : null))
  .then(body => body?.state ?? null, () => null)

async function wake() {
  if (await apiResponds()) return
  if (!(await requestWake())) return

  setStatus('waking')
  const deadline = Date.now() + GIVE_UP_MS
  while (Date.now() < deadline) {
    await sleep(POLL_MS)
    // POST diulang: VM yang tadinya masih "deallocating" baru bisa dinyalakan setelah benar-benar mati.
    if ((await requestWake()) === 'running' && (await apiResponds())) {
      window.location.reload()
      return
    }
  }
  setStatus('failed')
}

// Dipanggil saat permintaan API gagal tanpa jawaban (jaringan putus atau timeout).
export function wakeServer() {
  running ??= wake().finally(() => { running = null })
  return running
}
