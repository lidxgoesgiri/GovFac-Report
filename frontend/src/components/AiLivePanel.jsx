import { Link } from 'react-router-dom'
import { AlertTriangle, CheckCircle2, Loader2, Pencil, Radio, Sparkles, XCircle } from 'lucide-react'
import { Button, cx } from './ui'
import { CRITICALITY_LABEL } from '../constants'

const VERDICT_META = {
  pass: { label: 'Lolos ke Admin', badge: 'bg-brand-50 text-on-brand-50', tone: 'text-brand' },
  flag: { label: 'Perlu tinjauan Admin', badge: 'bg-sun-50 text-on-sun-50', tone: 'text-[#B45309] dark:text-[#FCD58A]' },
  fail: { label: 'Perlu perbaikan', badge: 'bg-danger-50 text-on-danger-50', tone: 'text-danger' },
}

/**
 * Kartu streaming validasi AI real-time via WebSocket (Laravel Reverb + Claude SSE).
 * Tampil langsung di bawah foto bukti selama laporan berada di tahap `ai_validation`
 * dan tetap mempertahankan hasil streaming setelah selesai agar warga tidak perlu refresh.
 */
export default function AiLivePanel({ report, stream, wsState, canEdit }) {
  const isValidating = report.status === 'ai_validation'
  const phase = isValidating ? (stream?.phase || 'started') : (stream?.phase || 'completed')
  const isStreaming = isValidating && phase === 'streaming'
  const isDone = !isValidating || phase === 'completed'
  const verdict = stream?.verdict || null
  const criticality = stream?.criticality || report.criticality || null
  const score = stream?.score ?? null
  const reasons = stream?.reasons || []
  const model = stream?.model || null
  const meta = verdict ? VERDICT_META[verdict] : null

  const title = !isDone
    ? 'Pemeriksaan AI secara langsung'
    : verdict === 'fail'
      ? 'Validasi AI: laporan perlu diperbaiki'
      : verdict === 'flag'
        ? 'Validasi AI selesai · perlu tinjauan manual Admin'
        : 'Lolos pemeriksaan AI'

  const statusText = phase === 'thinking'
    ? 'AI sedang menganalisis foto kerusakan, indikasi keaslian gambar, dan kecocokan keterangan...'
    : phase === 'streaming'
      ? 'Menuliskan hasil pemeriksaan AI secara langsung...'
      : 'Menghubungkan ke Claude AI untuk memeriksa foto bukti dan keterangan laporan...'

  const iconCls = !isDone
    ? 'bg-brand-50 text-brand'
    : verdict === 'fail'
      ? 'bg-danger-50 text-on-danger-50'
      : verdict === 'flag'
        ? 'bg-sun-50 text-on-sun-50'
        : 'bg-brand-50 text-brand'

  return (
    <section
      aria-live="polite"
      className={cx(
        'anim-fade rounded-card bg-surface p-4 shadow-card ring-1 sm:p-5 print:hidden',
        !isDone ? 'ring-brand/30' : verdict === 'fail' ? 'ring-danger/35' : verdict === 'flag' ? 'ring-sun/45' : 'ring-brand/25',
      )}
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className={cx('flex h-10 w-10 shrink-0 items-center justify-center rounded-full', iconCls)}>
            {!isDone
              ? <Sparkles size={19} className="animate-pulse" aria-hidden="true" />
              : verdict === 'fail'
                ? <XCircle size={19} aria-hidden="true" />
                : verdict === 'flag'
                  ? <AlertTriangle size={19} aria-hidden="true" />
                  : <CheckCircle2 size={19} aria-hidden="true" />}
          </span>
          <div>
            <h2 className="text-[15px] font-bold text-ink">{title}</h2>
            <p className="text-xs text-muted">
              {model ? `Model ${model}` : 'Validasi otomatis'}
              {!isDone && ' · pembaruan otomatis tanpa refresh'}
            </p>
          </div>
        </div>
        {!isDone ? (
          <span className={cx(
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
            wsState === 'connected' ? 'bg-brand-50 text-on-brand-50' : 'bg-subtle text-muted',
          )}>
            {wsState === 'connected'
              ? <><span className="h-2 w-2 rounded-full bg-brand animate-pulse" aria-hidden="true" />Live</>
              : <><Loader2 size={12} className="animate-spin" aria-hidden="true" />Menghubungkan</>}
          </span>
        ) : (
          <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1 text-xs font-semibold text-muted">
            <Radio size={12} aria-hidden="true" />Selesai
          </span>
        )}
      </div>

      {(meta || criticality || score != null) && (
        <div className="mt-3.5 flex flex-wrap items-center gap-2">
          {meta && <span className={cx('inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold', meta.badge)}>{meta.label}</span>}
          {criticality && (
            <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1 text-xs font-semibold text-ink">
              <AlertTriangle size={12} className="text-muted" aria-hidden="true" />
              Urgensi {CRITICALITY_LABEL[criticality] || criticality}
            </span>
          )}
          {score != null && (
            <span className="inline-flex items-center rounded-full bg-subtle px-2.5 py-1 text-xs font-medium tabular-nums text-muted">
              Keyakinan {Math.round(score * 100)}%
            </span>
          )}
        </div>
      )}

      {reasons.length > 0 ? (
        <div className="mt-3.5 rounded-2xl bg-subtle/80 p-3.5">
          <p className="mb-2 text-xs font-semibold text-muted">Catatan pemeriksaan AI</p>
          <ul className="space-y-1.5 text-sm leading-relaxed text-ink">
            {reasons.map((item, idx) => {
              const active = isStreaming && idx === reasons.length - 1
              return (
                <li key={idx} className="flex gap-2">
                  <span className="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-brand" aria-hidden="true" />
                  <span>
                    {item}
                    {active && <span className="ml-1 inline-block h-3.5 w-1.5 animate-pulse rounded-xs bg-brand align-middle" aria-hidden="true" />}
                  </span>
                </li>
              )
            })}
          </ul>
        </div>
      ) : !isDone && (
        <div className="mt-3.5 space-y-2.5 rounded-2xl bg-subtle/80 p-3.5">
          <p className="flex items-center gap-2 text-sm text-muted">
            <Loader2 size={15} className="shrink-0 animate-spin text-brand" aria-hidden="true" />
            <span>{statusText}</span>
          </p>
          <div className="space-y-2" aria-hidden="true">
            <div className="h-2.5 w-4/5 animate-pulse rounded-full bg-line" />
            <div className="h-2.5 w-3/5 animate-pulse rounded-full bg-line" />
          </div>
        </div>
      )}

      {isDone && stream?.auto_corrected && (
        <div className="mt-3.5 rounded-2xl bg-brand-50/80 p-3.5 text-sm text-on-brand-50">
          <p className="font-semibold">Judul, keterangan, atau tagar telah dirapikan otomatis oleh AI sesuai foto dan laporan Anda.</p>
          {stream.correction_summary?.length > 0 && (
            <ul className="mt-1.5 list-disc space-y-1 pl-5 text-xs opacity-90">
              {stream.correction_summary.map((item, idx) => <li key={idx}>{item}</li>)}
            </ul>
          )}
        </div>
      )}

      {isDone && verdict === 'fail' && canEdit && (
        <div className="mt-3.5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-danger-50 p-3.5 text-sm text-on-danger-50">
          <p className="font-medium">Perbaiki foto atau keterangan sesuai catatan AI di atas lalu kirim ulang.</p>
          <Link to={`/user/reports/${report.id}/edit`}>
            <Button variant="danger"><Pencil size={15} />Perbaiki laporan</Button>
          </Link>
        </div>
      )}
    </section>
  )
}
