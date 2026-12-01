// Recordings are named and read in the phone's time zone.
const TIME_ZONE = 'Asia/Jakarta';

export const STATUS_LABEL = {
    pending: 'Menunggu',
    processing: 'Diproses',
    done: 'Selesai',
    failed: 'Gagal',
};

export const TAG_LABEL = {
    keluarga: 'Keluarga',
    teman: 'Teman',
    pekerjaan: 'Pekerjaan',
    klien: 'Klien',
    janji_temu: 'Janji temu',
    keuangan: 'Keuangan',
    kesehatan: 'Kesehatan',
    lainnya: 'Lainnya',
};

export function formatDateTime(iso) {
    if (!iso) {
        return '-';
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: TIME_ZONE }).format(new Date(iso));
}

export function formatDuration(seconds) {
    if (seconds == null) {
        return '-';
    }

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

export function formatOffset(milliseconds) {
    return formatDuration(Math.floor(milliseconds / 1000));
}
