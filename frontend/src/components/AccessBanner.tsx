import { AlertTriangle, Info, Lock } from 'lucide-react';
import { formatDate } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import type { Access } from '../me';
import { cn } from '../lib/utils';

const TEXT: Record<string, MessageKey> = {
  trial: 'accessTrial',
  past_due: 'accessPastDue',
  read_only: 'accessReadOnly',
  blocked: 'accessBlocked',
};

/** The account's subscription state (DOMAIN §3), under the header on every page; the admin's own message after it. */
export function AccessBanner({ access }: { access: Access | undefined }) {
  const { t, locale } = useI18n();
  const banner = access?.banner;
  if (!banner) return null;
  const date = banner.ends_at ? formatDate(banner.ends_at.slice(0, 10), locale) : '';
  const text = t(banner.kind === 'trial' && !date ? 'accessTrialOpen' : TEXT[banner.kind]).replace('{date}', date);
  const warn = banner.kind !== 'trial';
  const Icon = banner.kind === 'trial' ? Info : banner.kind === 'blocked' ? Lock : AlertTriangle;
  return (
    <div
      role={warn ? 'alert' : 'status'}
      data-testid="access-banner"
      className={cn(
        'flex items-start gap-2 border-b px-4 py-2 text-xs sm:px-6 sm:text-sm',
        warn ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-brand-100 bg-brand-50 text-brand-900',
      )}
    >
      <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
      <p>
        {text}
        {banner.message ? <span className="ms-1 font-medium">{banner.message}</span> : null}
      </p>
    </div>
  );
}
