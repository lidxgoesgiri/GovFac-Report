import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { http } from './http'

const USE_MOCK = import.meta.env.VITE_USE_MOCK === 'true'

let echoInstance = null
const channelRefs = new Map()

function resolveWsHost() {
  if (import.meta.env.VITE_REVERB_HOST) return import.meta.env.VITE_REVERB_HOST
  try {
    return new URL(http.defaults.baseURL, window.location.origin).hostname
  } catch {
    return window.location.hostname
  }
}

function getEcho() {
  if (USE_MOCK) return null
  if (echoInstance) return echoInstance

  const scheme = (import.meta.env.VITE_REVERB_SCHEME || 'http').toLowerCase()
  const port = Number(import.meta.env.VITE_REVERB_PORT || (scheme === 'https' ? 443 : 8081))
  const key = import.meta.env.VITE_REVERB_APP_KEY || 'govfac-reverb-key'

  if (!key) return null

  window.Pusher = Pusher

  echoInstance = new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: resolveWsHost(),
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    // Menggunakan klien axios http agar cookie JWT httpOnly, header X-XSRF-TOKEN, dan refresh 401 otomatis ikut berjalan.
    authorizer: channel => ({
      authorize: (socketId, callback) => {
        http.post('/broadcasting/auth', {
          socket_id: socketId,
          channel_name: channel.name,
        })
          .then(res => callback(false, res.data))
          .catch(err => callback(true, err))
      },
    }),
  })

  return echoInstance
}

export function disconnectRealtime() {
  channelRefs.clear()
  if (echoInstance) {
    echoInstance.disconnect()
    echoInstance = null
  }
}

function acquireChannel(echo, name) {
  const count = channelRefs.get(name) || 0
  channelRefs.set(name, count + 1)
  return echo.private(name)
}

function releaseChannel(echo, name) {
  const next = (channelRefs.get(name) || 1) - 1
  if (next <= 0) {
    channelRefs.delete(name)
    echo.leave(name)
  } else {
    channelRefs.set(name, next)
  }
}

function mapConnectionState(raw) {
  if (raw === 'connected') return 'connected'
  if (raw === 'connecting' || raw === 'initialized') return 'connecting'
  return 'disconnected'
}

/**
 * Berlangganan pembaruan validasi AI & streaming real-time untuk satu laporan (private-reports.{id}).
 */
export function subscribeReportAi(reportId, { onEvent, onSubscribed, onStateChange } = {}) {
  const echo = getEcho()
  if (!echo || !reportId) {
    onStateChange?.('disconnected')
    return () => {}
  }

  const channelName = `reports.${reportId}`
  const channel = acquireChannel(echo, channelName)
  const connection = echo.connector?.pusher?.connection

  const handleState = ({ current }) => onStateChange?.(mapConnectionState(current))
  const handleEvent = payload => onEvent?.(payload)
  const handleSubscribed = () => onSubscribed?.()

  if (connection) {
    onStateChange?.(mapConnectionState(connection.state))
    connection.bind('state_change', handleState)
  }

  channel.listen('.ai.validation.updated', handleEvent)
  channel.subscription?.bind('pusher:subscription_succeeded', handleSubscribed)
  if (channel.subscription?.subscribed) {
    handleSubscribed()
  }

  return () => {
    channel.stopListening('.ai.validation.updated', handleEvent)
    channel.subscription?.unbind('pusher:subscription_succeeded', handleSubscribed)
    if (connection) {
      connection.unbind('state_change', handleState)
    }
    releaseChannel(echo, channelName)
  }
}

/**
 * Berlangganan pembaruan selesai validasi AI untuk seluruh laporan milik seorang warga (private-users.{id}.reports).
 */
export function subscribeUserReports(userId, { onEvent } = {}) {
  const echo = getEcho()
  if (!echo || !userId) return () => {}

  const channelName = `users.${userId}.reports`
  const channel = acquireChannel(echo, channelName)
  const handleEvent = payload => onEvent?.(payload)

  channel.listen('.ai.validation.updated', handleEvent)

  return () => {
    channel.stopListening('.ai.validation.updated', handleEvent)
    releaseChannel(echo, channelName)
  }
}
