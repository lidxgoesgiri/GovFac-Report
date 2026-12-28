import { useState } from 'react'
import { useApp } from '../context/AppContext'
import { Button, Field } from './ui'
import { saveSchedule } from '../services'

const todayLocal = () => new Date().toLocaleDateString('en-CA')

// Jadwal baru (POST) butuh tanggal mulai, target selesai, dan pelaksana. Jadwal yang sudah ada hanya
// bisa digeser tanggalnya dengan alasan (PATCH); jadwal tidak dapat dihapus.
export default function ScheduleForm({ report, onSaved, onCancel, cancelLabel = 'Batal' }) {
  const { toast } = useApp()
  const existing = report.schedule
  const [f, setF] = useState({ date: existing?.date || '', endDate: existing?.endDate || '', executor: '', note: '', reason: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = k => e => setF(v => ({ ...v, [k]: e.target.value }))

  const save = async ev => {
    ev.preventDefault()
    const e = {}
    if (!f.date) e.date = 'Pilih tanggal mulai.'
    else if (!existing && f.date < todayLocal()) e.date = 'Tanggal mulai tidak boleh di masa lalu.'
    if (!f.endDate) e.endDate = 'Pilih target selesai.'
    else if (f.date && f.endDate < f.date) e.endDate = 'Target selesai tidak boleh sebelum tanggal mulai.'
    if (!existing && !f.executor.trim()) e.executor = 'Nama pelaksana wajib diisi.'
    if (existing && !f.reason.trim()) e.reason = 'Alasan perubahan wajib diisi.'
    setErrors(e)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await saveSchedule(report.id, { date: f.date, endDate: f.endDate, executor: f.executor.trim(), note: f.note.trim(), reason: f.reason.trim() }, existing)
      onSaved()
    } catch (err) { setErrors(err.fields || {}); toast(err.message, 'error'); setBusy(false) }
  }

  return (
    <form onSubmit={save} noValidate className="space-y-3">
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Tanggal mulai" type="date" value={f.date} error={errors.date || errors.start_date} onChange={set('date')} />
        <Field label="Target selesai" type="date" value={f.endDate} error={errors.endDate || errors.target_end_date} onChange={set('endDate')} />
      </div>
      {existing ? (
        <Field label="Alasan perubahan" as="textarea" rows={3} maxLength={1000} value={f.reason} error={errors.reason} onChange={set('reason')} />
      ) : (
        <>
          <Field label="Pelaksana" placeholder="Contoh: Dinas PU Bina Marga" maxLength={150} value={f.executor} error={errors.executor || errors.executor_name} onChange={set('executor')} />
          <Field label="Catatan pekerjaan (opsional)" as="textarea" rows={2} maxLength={1000} value={f.note} error={errors.note} onChange={set('note')} />
        </>
      )}
      <div className="flex flex-wrap justify-end gap-2 pt-1">
        {onCancel && <Button type="button" variant="outline" disabled={busy} onClick={onCancel}>{cancelLabel}</Button>}
        <Button type="submit" className="flex-1 sm:flex-none" loading={busy}>Simpan jadwal</Button>
      </div>
    </form>
  )
}
