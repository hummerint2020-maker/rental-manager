import { Link } from 'react-router-dom';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { BrandMark } from '../components/Brand';
import { useI18n } from '../i18n';
import { ApiError } from '../api';

/**
 * Owners and managers of a suspended or closed account (DOMAIN §3); the platform admin's message when set. Whoever can
 * export is told the data may be purged 30 days after the suspension, with the export card right below.
 */
export function AccountBlocked({ message, canExport = false }: { message: string; canExport?: boolean }) {
  const { t } = useI18n();
  return (
    <section role="alert" className="flex flex-col gap-4">
      <h1 className="text-xl font-bold sm:text-2xl">{t('accessBlockedTitle')}</h1>
      <Card>
        <p className="leading-8 text-slate-600">{t('accessBlockedBody')}</p>
        {message ? <p className="mt-2 font-medium text-slate-900">{message}</p> : null}
        {canExport ? <p className="mt-2 leading-8 text-slate-600">{t('accessBlockedPurge')}</p> : null}
      </Card>
    </section>
  );
}

export function NotFound() {
  const { t } = useI18n();
  return (
    <section className="flex flex-col items-start gap-4">
      <h1 className="text-xl font-bold sm:text-2xl">{t('notFound')}</h1>
      <p className="text-slate-600">{t('notFoundHint')}</p>
      <Button asChild variant="outline">
        <Link to="/">{t('home')}</Link>
      </Button>
    </section>
  );
}

export function Loading() {
  const { t } = useI18n();
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-4 bg-canvas text-sm text-slate-600" aria-busy="true">
      <BrandMark className="size-12 animate-pulse" />
      {t('loading')}
    </main>
  );
}

/** /me itself failed for a reason other than sign-in: say so, with the request id for support. */
export function Failed({ error }: { error: Error }) {
  const { t } = useI18n();
  const api = error instanceof ApiError ? error : null;
  return (
    <main className="flex min-h-screen items-center justify-center bg-canvas px-4 text-start text-slate-900">
      <Card className="w-full max-w-md" role="alert">
        <p className="font-bold text-red-800">{api?.message || t('somethingWrong')}</p>
        {api?.requestId ? (
          <p className="mt-2 text-sm text-slate-600">
            {t('requestId')}: <span dir="ltr" className="font-mono">{api.requestId}</span>
          </p>
        ) : null}
      </Card>
    </main>
  );
}
