import { STATUS_LABEL } from './format';

const STYLE = {
    pending: 'bg-stone-100 text-stone-700',
    processing: 'bg-amber-50 text-amber-800',
    done: 'bg-teal-50 text-teal-800',
    failed: 'bg-rose-50 text-rose-800',
};

export default function StatusBadge({ status }) {
    return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${STYLE[status] ?? STYLE.pending}`}>{STATUS_LABEL[status] ?? status}</span>;
}
