import { useEffect, useState } from 'react'
import { Loader2 } from 'lucide-react'
import { onWakeStatus, wakeServer } from '../services/wake'
import { BrandMark, Button } from './ui'

// Layar tunggu saat VM backend sedang dinyalakan dari kondisi tidur (lihat services/wake.js).
export default function ServerWake() {
  const [status, setStatus] = useState('idle')
  useEffect(() => onWakeStatus(setStatus), [])

  if (status === 'idle') return null
  const failed = status === 'failed'

  return (
    <div role="alertdialog" aria-modal="true" aria-labelledby="server-wake-title" aria-describedby="server-wake-text" className="fixed inset-0 z-[70] flex items-center justify-center bg-canvas/95 p-6 backdrop-blur-sm">
      <div className="anim-pop w-full max-w-sm rounded-card bg-surface p-6 text-center shadow-pop">
        <BrandMark className="mx-auto h-12 w-12" />
        <h2 id="server-wake-title" className="mt-4 text-lg font-semibold text-ink">
          {failed ? 'Server belum bisa dinyalakan' : 'Menyalakan server…'}
        </h2>
        <p id="server-wake-text" className="mt-2 text-sm text-muted">
          {failed
            ? 'Coba lagi beberapa saat lagi.'
            : 'Server dimatikan otomatis saat tidak dipakai agar hemat biaya. Biasanya butuh 1–2 menit, lalu halaman dimuat ulang sendiri.'}
        </p>
        {failed
          ? <Button className="mt-5 w-full" onClick={() => wakeServer()}>Coba lagi</Button>
          : <Loader2 className="mx-auto mt-5 h-6 w-6 animate-spin text-brand" aria-hidden="true" />}
      </div>
    </div>
  )
}
