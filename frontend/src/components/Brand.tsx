import { useI18n } from '../i18n';
import { cn } from '../lib/utils';

/** The app's mark: a building with a lit door. */
export function BrandMark({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 32" className={cn('size-9 shrink-0', className)} aria-hidden>
      <rect width="32" height="32" rx="9" className="fill-brand-700" />
      <path d="M8.5 24.5V12.2c0-.5.3-1 .8-1.2l7-3.3c.8-.4 1.7.2 1.7 1.1v15.7" className="fill-brand-300" />
      <path d="M18 24.5V13.6h4.3c.7 0 1.2.5 1.2 1.2v9.7" className="fill-white" />
      <rect x="11.3" y="13.7" width="3.8" height="2.2" rx=".6" className="fill-brand-700" />
      <rect x="11.3" y="17.7" width="3.8" height="2.2" rx=".6" className="fill-brand-700" />
      <rect x="19.6" y="19.7" width="2.4" height="4.8" rx=".6" className="fill-amber-400" />
      <path d="M6.5 24.5h19" strokeWidth="1.6" strokeLinecap="round" className="stroke-white" />
    </svg>
  );
}

export function Brand({ className }: { className?: string }) {
  const { t } = useI18n();
  return (
    <span className={cn('flex items-center gap-2.5 text-lg font-bold text-brand-900', className)}>
      <BrandMark />
      {t('appName')}
    </span>
  );
}
