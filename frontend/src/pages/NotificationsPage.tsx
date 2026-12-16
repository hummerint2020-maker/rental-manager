import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { CheckCheck, ChevronLeft, ChevronRight } from 'lucide-react';
import { api, apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { useI18n } from '../i18n';
import { formatMoment } from '../maintenance';
import { useMe } from '../me';
import {
  emailKindLabels,
  notificationDetail,
  notificationLabels,
  notificationLink,
  type AppNotification,
  type NotificationPreferences,
} from '../notifications';
import { cn } from '../lib/utils';

const PER_PAGE = 25;

/** The member's notifications (PLAN T8.1), newest first, and their email choices; in-app is always on. */
export function NotificationsPage() {
  const { t, locale } = useI18n();
  const renter = useMe().data?.current?.role === 'renter';
  const client = useQueryClient();
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const unreadOnly = params.get('filter') === 'unread';
  const query = new URLSearchParams({ page: String(page), per_page: String(PER_PAGE) });
  if (unreadOnly) query.set('filter', 'unread');
  const list = useQuery({
    queryKey: ['notifications', 'list', query.toString()],
    queryFn: () => apiPage<AppNotification>(`notifications?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const refresh = () => void client.invalidateQueries({ queryKey: ['notifications'] });
  const read = useMutation({
    mutationFn: (id: string) => api<AppNotification>('POST', `notifications/${id}/read`),
    onSuccess: refresh,
  });
  const readAll = useMutation({
    mutationFn: () => api<{ marked: number }>('POST', 'notifications/read-all'),
    onSuccess: refresh,
  });
  const total = list.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const show = (filter: string, target = 1) => {
    const next = new URLSearchParams();
    if (filter) next.set('filter', filter);
    if (target > 1) next.set('page', String(target));
    setParams(next);
  };
  const open = (item: AppNotification) => {
    const link = notificationLink(item, renter);
    if (item.read_at === null) read.mutate(item.id);
    if (link) navigate(link);
  };

  return (
    <section className={cn('flex flex-col gap-4', renter && 'mx-auto w-full max-w-md')}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('notifications')}</h1>
        <Button variant="outline" onClick={() => readAll.mutate()} disabled={readAll.isPending}>
          <CheckCheck className="size-4" aria-hidden />
          {t('markAllRead')}
        </Button>
      </div>

      <div role="tablist" aria-label={t('notifications')} className="flex gap-2">
        <Button role="tab" aria-selected={!unreadOnly} variant={unreadOnly ? 'ghost' : 'primary'} onClick={() => show('')}>
          {t('allNotifications')}
        </Button>
        <Button
          role="tab"
          aria-selected={unreadOnly}
          variant={unreadOnly ? 'primary' : 'ghost'}
          onClick={() => show('unread')}
        >
          {t('unreadNotifications')}
        </Button>
      </div>

      <Card className="p-0">
        {list.data && list.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{unreadOnly ? t('noUnreadNotifications') : t('noNotifications')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(list.data?.data ?? []).map((item) => {
              const detail = notificationDetail(item, t, locale);
              const unread = item.read_at === null;
              return (
                <li key={item.id}>
                  <button
                    type="button"
                    onClick={() => open(item)}
                    className="flex w-full items-start gap-3 px-4 py-3 text-start hover:bg-slate-50"
                  >
                    <span
                      aria-hidden
                      className={cn('mt-2 size-2 shrink-0 rounded-full', unread ? 'bg-teal-600' : 'bg-transparent')}
                    />
                    <span className="flex min-w-0 grow flex-col">
                      <span className={cn('text-sm', unread ? 'font-semibold' : 'text-slate-700')}>
                        {t(notificationLabels[item.type] ?? 'notifGeneric')}
                        {unread ? <span className="sr-only"> ({t('unreadNotifications')})</span> : null}
                      </span>
                      {detail ? (
                        <span className="truncate text-xs text-slate-600" dir="auto">
                          {detail}
                        </span>
                      ) : null}
                      <span className="text-xs text-slate-500">{formatMoment(item.created_at, locale)}</span>
                    </span>
                  </button>
                </li>
              );
            })}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={page <= 1} onClick={() => show(unreadOnly ? 'unread' : '', page - 1)}>
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button
            variant="outline"
            disabled={page >= pages}
            onClick={() => show(unreadOnly ? 'unread' : '', page + 1)}
          >
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}

      <EmailPreferences />
    </section>
  );
}

function EmailPreferences() {
  const { t } = useI18n();
  const client = useQueryClient();
  const preferences = useQuery({
    queryKey: ['notifications', 'preferences'],
    queryFn: () => api<NotificationPreferences>('GET', 'notifications/preferences'),
  });
  const save = useMutation({
    mutationFn: (email: Record<string, boolean>) =>
      api<NotificationPreferences>('PUT', 'notifications/preferences', { email }),
    onSuccess: (saved) => client.setQueryData(['notifications', 'preferences'], saved),
  });
  const kinds = Object.entries(preferences.data?.email ?? {});
  if (kinds.length === 0) return null;
  return (
    <Card className="flex flex-col gap-3 p-4">
      <h2 className="font-semibold">{t('emailPreferences')}</h2>
      <p className="text-sm text-slate-600">{t('emailPreferencesHint')}</p>
      {kinds.map(([kind, on]) => (
        <label key={kind} className="flex min-h-11 items-center gap-3 text-sm">
          <input
            type="checkbox"
            className="size-4 accent-teal-700"
            checked={on}
            disabled={save.isPending}
            onChange={(event) => save.mutate({ [kind]: event.target.checked })}
          />
          {t(emailKindLabels[kind] ?? 'notifGeneric')}
        </label>
      ))}
    </Card>
  );
}
