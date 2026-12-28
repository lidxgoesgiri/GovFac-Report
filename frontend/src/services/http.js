// Klien HTTP untuk API Laravel.
// Sesi memakai cookie httpOnly: frontend TIDAK pernah memegang token. Yang dikirim hanya
// cookie (withCredentials) dan header X-XSRF-TOKEN yang nilainya dibaca dari cookie XSRF-TOKEN.
import axios from 'axios'
import { API_BASE_URL } from '../constants'
import { wakeServer } from './wake'

const SAFE_METHODS = ['get', 'head', 'options']
// Saat VM backend tidur, koneksi ke IP-nya menggantung, bukan langsung ditolak. Batas waktu ini
// membuat GET cepat gagal sehingga layar "Menyalakan server" muncul. Unggahan (POST) tidak dibatasi.
const GET_TIMEOUT_MS = 20000

// Untuk deploy lintas domain (mis. Vercel + Azure), cookie XSRF-TOKEN milik domain backend
// tidak dapat dibaca oleh document.cookie di domain frontend. Backend mengekspos nilai
// X-XSRF-TOKEN lewat response header CORS pada setiap respons API, termasuk 401;
// kita simpan di memori lalu kirim balik pada setiap request mutasi.
let memoryXsrfToken = null
export const clearXsrfToken = () => { memoryXsrfToken = null }
const rememberXsrfToken = response => {
  const token = response?.headers?.['x-xsrf-token']
  if (token) memoryXsrfToken = token
}

export const http = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true,
  // Header XSRF hanya dikirim untuk permintaan yang mengubah data (backend memang hanya memeriksanya
  // di situ). GET tanpa header khusus tidak memicu preflight CORS, jadi satu permintaan lebih hemat.
  withXSRFToken: config => !SAFE_METHODS.includes((config.method || 'get').toLowerCase()),
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json' },
})

http.interceptors.request.use(config => {
  const method = (config.method || 'get').toLowerCase()
  if (method === 'get' && !config.timeout) config.timeout = GET_TIMEOUT_MS
  if (!SAFE_METHODS.includes(method) && memoryXsrfToken) {
    config.headers = config.headers || {}
    if (!config.headers['X-XSRF-TOKEN']) {
      config.headers['X-XSRF-TOKEN'] = memoryXsrfToken
    }
  }
  return config
})

const STATUS_MESSAGE = {
  403: 'Anda tidak berhak melakukan tindakan ini.',
  404: 'Data tidak ditemukan.',
  413: 'Ukuran berkas terlalu besar.',
  429: 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
}

// Ubah error axios menjadi Error biasa: `message` siap ditampilkan,
// `status` kode HTTP, `fields` pesan validasi per field (422).
export function toError(err) {
  if (err?.isApiError) return err
  const res = err?.response
  const fields = {}
  Object.entries(res?.data?.errors || {}).forEach(([k, v]) => { fields[k] = Array.isArray(v) ? v[0] : String(v) })
  let message
  if (!res) message = 'Tidak dapat terhubung ke server. Pastikan backend sedang berjalan.'
  else if (res.status === 422) message = Object.values(fields)[0] || res.data?.message || 'Data yang dikirim tidak valid.'
  else if (res.status >= 500) message = 'Terjadi kesalahan pada server. Coba lagi nanti.'
  // Pesan bawaan Laravel untuk 404 memuat nama kelas, jadi diganti dengan pesan kita.
  else if (res.status === 404 && /^(No query results|Not Found|The route)/.test(res.data?.message || '')) message = STATUS_MESSAGE[404]
  else message = (res.status !== 429 && res.data?.message) || STATUS_MESSAGE[res.status] || 'Permintaan gagal diproses.'
  const e = new Error(message)
  e.isApiError = true
  e.status = res?.status
  e.fields = fields
  return e
}

// Access token hanya berlaku 15 menit. Saat mendapat 401, tukar sekali lewat /auth/refresh
// lalu ulangi permintaan. Bila refresh gagal, sesi dianggap berakhir.
const NO_REFRESH = ['/auth/login', '/auth/register', '/auth/refresh', '/auth/logout', '/auth/forgot-password', '/auth/reset-password']
let refreshing = null
let onSessionExpired = () => {}
export const setSessionExpiredHandler = fn => { onSessionExpired = fn }

http.interceptors.response.use(
  response => {
    rememberXsrfToken(response)
    return response
  },
  async err => {
    const { config, response } = err
    // Setelah halaman dimuat ulang, token di memori sudah hilang. Respons 401 dari sesi yang
    // kedaluwarsa membawa token itu lagi, jadi /auth/refresh di bawah lolos pemeriksaan CSRF.
    rememberXsrfToken(response)
    // Tanpa jawaban sama sekali: server mungkin sedang tidur, coba bangunkan.
    if (!response && !axios.isCancel(err)) wakeServer()
    const canRefresh = response?.status === 401 && config && !config._retried && !NO_REFRESH.some(p => config.url.startsWith(p))
    if (canRefresh) {
      config._retried = true
      try {
        refreshing ??= http.post('/auth/refresh').finally(() => { refreshing = null })
        await refreshing
      } catch {
        clearXsrfToken()
        onSessionExpired()
        throw toError(err)
      }
      return http(config)
    }
    throw toError(err)
  },
)
