import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Bell } from 'lucide-react';
import { api } from '../api';
import { useI18n } from '../i18n';

/** The header bell: the unread count, checked every minute, and a link to the list. */
export function NotificationBell() {
  const { t } = useI18n();
  const unread = useQuery({
    queryKey: ['notifications', 'unread'],
    queryFn: () => api<{ count: number }>('GET', 'notifications/unread-count'),
    refetchInterval: 60_000,
    meta: { silent: true },
  });
  const count = unread.data?.count ?? 0;
  const label = count > 0 ? `${t('notifications')} (${count})` : t('notifications');
  return (
    <Link
      to="/notifications"
      aria-label={label}
      title={label}
      className="relative inline-flex size-11 shrink-0 items-center justify-center rounded-full text-slate-700 hover:bg-slate-100"
    >
      <Bell className="size-5" aria-hidden />
      {count > 0 ? (
        <span
          aria-hidden
          className="absolute top-1 end-1 min-w-4.5 rounded-full bg-red-600 px-1 ring-2 ring-white text-center text-xs leading-4.5 font-medium text-white"
        >
          {count > 99 ? '99+' : count}
        </span>
      ) : null}
    </Link>
  );
}
