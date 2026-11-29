import { Link } from '@inertiajs/react';
import type { PaginationLink } from '@/types';

export type { PaginationLink };

interface PaginationProps {
    links: PaginationLink[];
    variant?: 'store' | 'dashboard' | 'admin';
    preserveScroll?: boolean;
    className?: string;
}

const ENTITY_MAP: Record<string, string> = {
    '&laquo;': '«',
    '&raquo;': '»',
    '&lsaquo;': '‹',
    '&rsaquo;': '›',
    '&hellip;': '…',
    '&amp;': '&',
};

function decodePaginationLabel(label: string): string {
    let decoded = label;

    for (const [entity, replacement] of Object.entries(ENTITY_MAP)) {
        decoded = decoded.split(entity).join(replacement);
    }

    if (decoded === 'pagination.previous') {
        return '« Previous';
    }
    if (decoded === 'pagination.next') {
        return 'Next »';
    }

    return decoded.trim();
}

export default function Pagination({
    links,
    variant = 'store',
    preserveScroll = false,
    className = '',
}: PaginationProps) {
    if (!links || links.length <= 3) {
        return null;
    }

    const containerClass =
        variant === 'admin'
            ? `px-6 py-4 bg-slate-900 border-t border-slate-850 flex justify-center items-center flex-wrap gap-1 ${className}`
            : variant === 'dashboard'
            ? `p-4 border-t border-slate-100 flex justify-center items-center flex-wrap gap-1.5 ${className}`
            : `mt-12 flex justify-center items-center gap-1.5 flex-wrap ${className}`;

    const getItemClass = (link: PaginationLink): string => {
        if (variant === 'admin') {
            if (link.active) {
                return 'px-3 py-1.5 rounded-lg text-xs font-medium transition-colors bg-violet-600 text-white';
            }
            if (link.url) {
                return 'px-3 py-1.5 rounded-lg text-xs font-medium transition-colors bg-slate-800 text-slate-300 hover:bg-slate-700';
            }
            return 'px-3 py-1.5 rounded-lg text-xs font-medium text-slate-600 cursor-not-allowed';
        }

        if (variant === 'dashboard') {
            if (link.active) {
                return 'px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white';
            }
            if (link.url) {
                return 'px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200';
            }
            return 'px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-400 cursor-not-allowed';
        }

        if (link.active) {
            return 'px-3.5 py-2 text-xs font-semibold rounded-xl transition-all bg-indigo-600 text-white shadow-sm';
        }
        if (link.url) {
            return 'px-3.5 py-2 text-xs font-semibold rounded-xl transition-all bg-white hover:bg-slate-100 text-slate-700 border border-slate-200';
        }
        return 'px-3.5 py-2 text-xs font-semibold rounded-xl bg-slate-50 text-slate-400 cursor-not-allowed border border-slate-100';
    };

    return (
        <nav aria-label="Pagination" className={containerClass}>
            {links.map((link, idx) => {
                const labelText = decodePaginationLabel(link.label);
                const itemClass = getItemClass(link);

                if (!link.url) {
                    return (
                        <span key={`${idx}-${labelText}`} aria-disabled="true" className={itemClass}>
                            {labelText}
                        </span>
                    );
                }

                return (
                    <Link
                        key={`${idx}-${labelText}`}
                        href={link.url}
                        preserveScroll={preserveScroll}
                        aria-current={link.active ? 'page' : undefined}
                        className={itemClass}
                    >
                        {labelText}
                    </Link>
                );
            })}
        </nav>
    );
}
