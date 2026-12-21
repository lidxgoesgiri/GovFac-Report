import { useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { ExternalLink, Loader2, LocateFixed, MapPin, Search, X } from 'lucide-react'
import { REPORT_LIMITS as LIMIT } from '../constants'
import { Field, cx } from './ui'

// Pusat peta bawaan sebelum pengguna memilih titik (Surabaya, sesuai contoh formulir).
const DEFAULT_CENTER = [-7.257472, 112.752088]
const DEFAULT_ZOOM = 13
const PICKED_ZOOM = 16

// Peta langsung dari OpenStreetMap: tanpa API key, asalkan atribusinya tampil dan pemakaiannya wajar
// (https://operations.osmfoundation.org/policies/tiles/). CARTO, penyedia sebelumnya, kini mewajibkan API key.
const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'
const TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a>'

// Pin SVG inline agar selalu tajam dan tidak tergantung jalur gambar bawaan Leaflet di build Vite.
const PIN_ICON = L.divIcon({
  className: 'benahi-map-pin',
  html: `<svg width="36" height="44" viewBox="0 0 36 44" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter:drop-shadow(0 4px 6px rgba(15,63,39,.32))">
    <path d="M18 2C9.716 2 3 8.716 3 17C3 27.5 18 42 18 42C18 42 33 27.5 33 17C33 8.716 26.284 2 18 2Z" fill="#1B7A46" stroke="#FFFFFF" stroke-width="2.5"/>
    <circle cx="18" cy="16.5" r="5.5" fill="#FFFFFF"/>
  </svg>`,
  iconSize: [36, 44],
  iconAnchor: [18, 42],
})

const roundCoord = n => Number(Number(n).toFixed(6))
export const fmtCoords = (lat, lng) => `${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}`
export const googleMapsUrl = (lat, lng) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${lat},${lng}`)}`

function formatPlace(data) {
  if (!data) return ''
  const a = data.address || {}
  const primary = a.road || a.pedestrian || a.footway || a.amenity || a.building || a.neighbourhood || a.hamlet
  const area = a.village || a.suburb || a.city_district || a.town
  const city = a.city || a.county || a.municipality || a.state_district
  const parts = [primary, area, city].filter(Boolean).filter((v, i, arr) => arr.indexOf(v) === i)
  const text = parts.length ? parts.join(', ') : (data.display_name || '').split(',').slice(0, 3).map(s => s.trim()).filter(Boolean).join(', ')
  return text.slice(0, LIMIT.location)
}

async function reverseGeocode(lat, lng, signal) {
  const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=id&zoom=18`
  const res = await fetch(url, { signal, headers: { Accept: 'application/json' } })
  if (!res.ok) return ''
  const data = await res.json()
  return formatPlace(data)
}

async function searchPlaces(query, signal) {
  const url = `https://nominatim.openstreetmap.org/search?format=jsonv2&q=${encodeURIComponent(query)}&countrycodes=id&limit=5&addressdetails=1&accept-language=id`
  const res = await fetch(url, { signal, headers: { Accept: 'application/json' } })
  if (!res.ok) return []
  const items = await res.json()
  return items.map(item => ({
    id: item.place_id,
    lat: roundCoord(item.lat),
    lng: roundCoord(item.lon),
    title: formatPlace(item) || item.display_name,
    detail: item.display_name,
  }))
}

function geoErrorText(err) {
  if (err?.code === 1) return 'Izin lokasi ditolak. Aktifkan izin lokasi di browser atau tandai langsung di peta.'
  if (err?.code === 2) return 'Lokasi tidak dapat dideteksi saat ini. Coba lagi atau ketuk peta secara manual.'
  if (err?.code === 3) return 'Waktu deteksi lokasi habis. Coba lagi atau cari nama tempat di atas.'
  return 'Gagal mengambil lokasi perangkat. Silakan tandai titik langsung di peta.'
}

// onBehalf: dipakai petugas yang mencatat lokasi milik orang lain, jadi tombol "Lokasi saya" disembunyikan.
export function LocationPicker({ latitude, longitude, location, onChange, error, onBehalf }) {
  const mapEl = useRef(null)
  const mapRef = useRef(null)
  const markerRef = useRef(null)
  const reverseAbort = useRef(null)
  const onChangeRef = useRef(onChange)
  onChangeRef.current = onChange

  const [query, setQuery] = useState('')
  const [results, setResults] = useState([])
  const [searching, setSearching] = useState(false)
  const [resolving, setResolving] = useState(false)
  const [locating, setLocating] = useState(false)
  const [geoWarn, setGeoWarn] = useState('')

  const hasCoords = latitude != null && longitude != null

  const applyPoint = (rawLat, rawLng, { address = null, fly = false } = {}) => {
    const lat = roundCoord(rawLat)
    const lng = roundCoord(rawLng)
    setGeoWarn('')

    if (mapRef.current) {
      if (markerRef.current) {
        markerRef.current.setLatLng([lat, lng])
      } else {
        const m = L.marker([lat, lng], { icon: PIN_ICON, draggable: true }).addTo(mapRef.current)
        m.on('dragend', () => {
          const pos = m.getLatLng()
          applyPoint(pos.lat, pos.lng)
        })
        markerRef.current = m
      }
      if (fly) {
        mapRef.current.flyTo([lat, lng], Math.max(mapRef.current.getZoom(), PICKED_ZOOM), { duration: 0.5 })
      }
    }

    if (address !== null) {
      reverseAbort.current?.abort()
      setResolving(false)
      onChangeRef.current({ latitude: lat, longitude: lng, location: address.slice(0, LIMIT.location) })
      return
    }

    onChangeRef.current({ latitude: lat, longitude: lng })
    reverseAbort.current?.abort()
    const ctrl = new AbortController()
    reverseAbort.current = ctrl
    setResolving(true)
    reverseGeocode(lat, lng, ctrl.signal)
      .then(addr => {
        if (!ctrl.signal.aborted && addr) {
          onChangeRef.current({ latitude: lat, longitude: lng, location: addr })
        }
      })
      .catch(() => {})
      .finally(() => {
        if (!ctrl.signal.aborted) setResolving(false)
      })
  }

  // Pasang peta Leaflet sekali saat komponen tampil.
  useEffect(() => {
    const el = mapEl.current
    if (!el || mapRef.current) return

    const start = hasCoords ? [latitude, longitude] : DEFAULT_CENTER
    const map = L.map(el, {
      center: start,
      zoom: hasCoords ? PICKED_ZOOM : DEFAULT_ZOOM,
      zoomControl: true,
    })
    L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(map)
    mapRef.current = map

    if (hasCoords) {
      const m = L.marker([latitude, longitude], { icon: PIN_ICON, draggable: true }).addTo(map)
      m.on('dragend', () => {
        const pos = m.getLatLng()
        applyPoint(pos.lat, pos.lng)
      })
      markerRef.current = m
    }

    map.on('click', e => applyPoint(e.latlng.lat, e.latlng.lng))

    const ro = new ResizeObserver(() => map.invalidateSize())
    ro.observe(el)
    const t = setTimeout(() => map.invalidateSize(), 120)

    return () => {
      clearTimeout(t)
      ro.disconnect()
      reverseAbort.current?.abort()
      map.remove()
      mapRef.current = null
      markerRef.current = null
    }
  }, [])

  // Sinkronkan marker bila koordinat terisi setelah data edit selesai dimuat dari server.
  useEffect(() => {
    const map = mapRef.current
    if (!map || !hasCoords) return
    if (markerRef.current) {
      const cur = markerRef.current.getLatLng()
      if (Math.abs(cur.lat - latitude) > 1e-6 || Math.abs(cur.lng - longitude) > 1e-6) {
        markerRef.current.setLatLng([latitude, longitude])
        map.setView([latitude, longitude], Math.max(map.getZoom(), PICKED_ZOOM))
      }
    } else {
      const m = L.marker([latitude, longitude], { icon: PIN_ICON, draggable: true }).addTo(map)
      m.on('dragend', () => {
        const pos = m.getLatLng()
        applyPoint(pos.lat, pos.lng)
      })
      markerRef.current = m
      map.setView([latitude, longitude], PICKED_ZOOM)
    }
  }, [latitude, longitude])

  // Pencarian tempat dengan debounce agar tidak membanjiri Nominatim.
  useEffect(() => {
    const q = query.trim()
    if (q.length < 3) { setResults([]); setSearching(false); return }
    const ctrl = new AbortController()
    setSearching(true)
    const t = setTimeout(() => {
      searchPlaces(q, ctrl.signal)
        .then(items => { if (!ctrl.signal.aborted) setResults(items) })
        .catch(() => { if (!ctrl.signal.aborted) setResults([]) })
        .finally(() => { if (!ctrl.signal.aborted) setSearching(false) })
    }, 400)
    return () => { clearTimeout(t); ctrl.abort() }
  }, [query])

  const useMyLocation = () => {
    if (!navigator.geolocation) {
      setGeoWarn('Browser ini tidak mendukung deteksi lokasi GPS. Ketuk peta untuk menandai titik.')
      return
    }
    setLocating(true)
    setGeoWarn('')
    navigator.geolocation.getCurrentPosition(
      pos => {
        setLocating(false)
        applyPoint(pos.coords.latitude, pos.coords.longitude, { fly: true })
      },
      err => {
        setLocating(false)
        setGeoWarn(geoErrorText(err))
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 },
    )
  }

  const pickResult = item => {
    setQuery('')
    setResults([])
    applyPoint(item.lat, item.lng, { address: item.title, fly: true })
  }

  return (
    <div className="space-y-3.5">
      <div className="relative z-20">
        <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" aria-hidden="true" />
        <input
          type="search"
          value={query}
          onChange={e => setQuery(e.target.value)}
          placeholder="Cari nama jalan, gedung, atau kelurahan..."
          aria-label="Cari lokasi di peta"
          className="min-h-11 w-full rounded-ctl border border-line bg-surface py-2.5 pl-10 pr-10 text-base text-ink outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-sm"
        />
        {(query || searching) && (
          <span className="absolute right-2.5 top-1/2 -translate-y-1/2">
            {searching
              ? <Loader2 size={16} className="animate-spin text-muted" aria-hidden="true" />
              : <button type="button" onClick={() => { setQuery(''); setResults([]) }} aria-label="Hapus pencarian lokasi" className="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-subtle hover:text-ink"><X size={15} /></button>}
          </span>
        )}
        {results.length > 0 && (
          <ul role="listbox" aria-label="Hasil pencarian lokasi" className="absolute inset-x-0 top-full mt-1.5 max-h-60 overflow-y-auto rounded-2xl border border-line bg-surface p-1.5 shadow-pop">
            {results.map(item => (
              <li key={item.id}>
                <button
                  type="button"
                  onClick={() => pickResult(item)}
                  className="flex w-full items-start gap-2.5 rounded-xl px-3 py-2.5 text-left transition hover:bg-brand-50"
                >
                  <MapPin size={16} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-ink">{item.title}</span>
                    <span className="block truncate text-xs text-muted">{item.detail}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>

      {/* isolate + z-0 mengurung z-index internal Leaflet agar tidak menutupi header, navigasi bawah, atau dropdown hasil cari. */}
      <div className={cx('relative isolate z-0 overflow-hidden rounded-2xl border-2 bg-subtle', error ? 'border-danger' : 'border-line')}>
        <div ref={mapEl} className="h-[300px] w-full sm:h-[360px]" aria-label="Peta pilih titik lokasi kerusakan" />
        <div className="pointer-events-none absolute inset-x-3 top-3 z-[450] flex justify-center">
          <span className="rounded-full bg-surface/95 px-3 py-1 text-xs font-semibold text-ink shadow-card ring-1 ring-line backdrop-blur">
            {hasCoords ? 'Geser pin atau ketuk peta untuk mengubah titik' : 'Ketuk peta untuk menandai titik lokasi'}
          </span>
        </div>
        {!onBehalf && <button
          type="button"
          onClick={useMyLocation}
          disabled={locating}
          className="absolute bottom-3 right-3 z-[450] inline-flex min-h-10 items-center gap-1.5 rounded-full bg-surface px-3.5 py-2 text-xs font-bold text-ink shadow-card ring-1 ring-line transition hover:border-brand hover:bg-brand-50 hover:text-brand disabled:opacity-60"
        >
          {locating ? <Loader2 size={15} className="animate-spin text-brand" aria-hidden="true" /> : <LocateFixed size={15} className="text-brand" aria-hidden="true" />}
          {locating ? 'Mencari GPS...' : 'Lokasi saya'}
        </button>}
      </div>

      {geoWarn && <p className="text-xs font-medium text-danger" role="alert">{geoWarn}</p>}
      {error && <p className="text-xs font-medium text-danger" role="alert">{error}</p>}

      {hasCoords && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-brand-50/70 px-3.5 py-2.5 text-xs">
          <span className="inline-flex items-center gap-1.5 font-semibold text-on-brand-50">
            <MapPin size={14} className="shrink-0 text-brand" aria-hidden="true" />
            Titik terpilih: <span className="font-mono">{fmtCoords(latitude, longitude)}</span>
          </span>
          {resolving && <span className="inline-flex items-center gap-1 text-muted"><Loader2 size={12} className="animate-spin" aria-hidden="true" />Mencari nama jalan...</span>}
        </div>
      )}

      <Field
        label={onBehalf ? 'Nama jalan / patokan' : 'Nama jalan / patokan (opsional)'}
        maxLength={LIMIT.location}
        placeholder="Terisi otomatis dari peta, bisa Anda lengkapi (mis. Depan Pasar Wonokromo)"
        value={location || ''}
        onChange={e => onChange({ location: e.target.value })}
        hint="Bantu petugas menemukan titik persisnya dengan patokan sekitar."
      />
    </div>
  )
}

export function LocationPreviewMap({ latitude, longitude, location, height = 'h-48', compact = false }) {
  const mapEl = useRef(null)
  const hasCoords = latitude != null && longitude != null

  useEffect(() => {
    const el = mapEl.current
    if (!el || !hasCoords) return

    const map = L.map(el, {
      center: [latitude, longitude],
      zoom: PICKED_ZOOM,
      zoomControl: false,
      dragging: false,
      scrollWheelZoom: false,
      doubleClickZoom: false,
      boxZoom: false,
      keyboard: false,
      touchZoom: false,
    })
    L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(map)
    L.marker([latitude, longitude], { icon: PIN_ICON, interactive: false }).addTo(map)

    const ro = new ResizeObserver(() => map.invalidateSize())
    ro.observe(el)
    const t = setTimeout(() => map.invalidateSize(), 120)

    return () => {
      clearTimeout(t)
      ro.disconnect()
      map.remove()
    }
  }, [latitude, longitude, hasCoords, compact])

  if (!hasCoords) return null

  return (
    <div className="space-y-2.5">
      <div className="relative isolate z-0 overflow-hidden rounded-2xl border border-line bg-subtle">
        <div ref={mapEl} className={cx('w-full', height)} aria-label="Peta lokasi kejadian" />
      </div>
      {!compact && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
          <div className="min-w-0 flex-1">
            {location && <p className="font-semibold text-ink">{location}</p>}
            <p className="font-mono text-xs text-muted">{fmtCoords(latitude, longitude)}</p>
          </div>
          <a
            href={googleMapsUrl(latitude, longitude)}
            target="_blank"
            rel="noreferrer"
            className="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-line bg-surface px-3.5 py-1.5 text-xs font-bold text-brand transition hover:border-brand hover:bg-brand-50"
          >
            Buka di Google Maps
            <ExternalLink size={13} aria-hidden="true" />
          </a>
        </div>
      )}
    </div>
  )
}
