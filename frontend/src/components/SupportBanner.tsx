import { LifeBuoy } from 'lucide-react';
import { useI18n } from '../i18n';
import { formatInstant, type Support } from '../me';

/** Shown on every page while a System Admin works in the account through a support grant (DOMAIN §17). */
export function SupportBanner({ support }: { support: Support | null | undefined }) {
  const { t, locale } = useI18n();
  if (!support) return null;
  const date = support.expires_at ? formatInstant(support.expires_at, locale) : '';
  const key = support.scope === 'read_write' ? 'supportBannerReadWrite' : 'supportBannerReadOnly';
  return (
    <div
      role="status"
      data-testid="support-banner"
      className="flex items-start gap-2 border-b border-violet-200 bg-violet-50 px-4 py-2 text-sm text-violet-900"
    >
      <LifeBuoy className="mt-0.5 size-4 shrink-0" aria-hidden />
      <p className="font-medium">{t(key).replace('{date}', date)}</p>
    </div>
  );
}
