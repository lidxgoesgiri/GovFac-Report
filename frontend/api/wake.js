// Fungsi Vercel: membangunkan VM backend di Azure yang tidur (deallocate) karena idle.
// Lihat backend/docker/azure/idle-sleep.sh untuk sisi yang menidurkannya.
//
//   GET  /api/wake  -> { state }  status daya VM: running, starting, deallocated, ...
//   POST /api/wake  -> { state }  menyalakan VM bila sedang mati
//
// Env Vercel: AZURE_TENANT_ID, AZURE_CLIENT_ID, AZURE_CLIENT_SECRET, AZURE_VM_RESOURCE_ID.
// Service principal-nya hanya boleh membaca dan menyalakan VM itu, tidak bisa mengubah apa pun.
const ARM = 'https://management.azure.com'
const API_VERSION = '2024-07-01'
const ASLEEP = ['deallocated', 'stopped']

const json = (body, status = 200) => Response.json(body, { status, headers: { 'Cache-Control': 'no-store' } })

async function armToken() {
  const { AZURE_TENANT_ID, AZURE_CLIENT_ID, AZURE_CLIENT_SECRET } = process.env
  const res = await fetch(`https://login.microsoftonline.com/${AZURE_TENANT_ID}/oauth2/v2.0/token`, {
    method: 'POST',
    body: new URLSearchParams({
      grant_type: 'client_credentials',
      client_id: AZURE_CLIENT_ID,
      client_secret: AZURE_CLIENT_SECRET,
      scope: `${ARM}/.default`,
    }),
  })
  if (!res.ok) throw new Error(`token: HTTP ${res.status}`)
  return (await res.json()).access_token
}

async function powerState(vmId, token) {
  const res = await fetch(`${ARM}${vmId}/instanceView?api-version=${API_VERSION}`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!res.ok) throw new Error(`instanceView: HTTP ${res.status}`)
  const { statuses = [] } = await res.json()
  const power = statuses.find(s => s.code?.startsWith('PowerState/'))
  return power ? power.code.slice('PowerState/'.length) : 'unknown'
}

async function start(vmId, token) {
  const res = await fetch(`${ARM}${vmId}/start?api-version=${API_VERSION}`, {
    method: 'POST',
    body: '',
    headers: { Authorization: `Bearer ${token}` },
  })
  // 409: VM sedang dalam operasi lain (mis. masih deallocating); klien akan mencoba lagi.
  if (!res.ok && res.status !== 409) throw new Error(`start: HTTP ${res.status}`)
}

export default {
  async fetch(request) {
    if (request.method !== 'GET' && request.method !== 'POST') {
      return json({ message: 'Method not allowed.' }, 405)
    }

    const vmId = process.env.AZURE_VM_RESOURCE_ID
    if (!vmId) return json({ message: 'Wake belum dikonfigurasi.' }, 501)

    try {
      const token = await armToken()
      const state = await powerState(vmId, token)

      if (request.method === 'POST' && ASLEEP.includes(state)) {
        await start(vmId, token)
        return json({ state: 'starting' })
      }

      return json({ state })
    } catch (error) {
      console.error('wake failed:', error)
      return json({ message: 'Gagal menghubungi Azure.' }, 502)
    }
  },
}
