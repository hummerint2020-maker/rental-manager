import { useQuery } from '@tanstack/react-query';
import { useParams } from 'react-router-dom';
import { CircleCheck, CircleX } from 'lucide-react';
import { api, ApiError } from '../api';
import { Card } from '../components/ui/card';
import { LanguageSelect } from '../components/LanguageSelect';
import { formatDate, formatMoney, type Money } from '../contracts';
import { useI18n } from '../i18n';

/** What the public check returns (PLAN T12.2): only what the receipt prints, the renter's name masked. */
export interface VerifiedReceipt {
  number: string;
  status: 'issued' | 'voided';
  issuer: string | null;
  locale: 'ar' | 'en';
  renter: string;
  issued_on: string | null;
  received_on: string;
  amount: Money;
  voided_at: string | null;
  replaced_by: string | null;
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  );
}

/** /app/verify/:token, opened from a receipt's QR code or link by anyone, without signing in. */
export function VerifyReceiptPage() {
  const { token = '' } = useParams();
  const { t, locale } = useI18n();
  const check = useQuery({
    queryKey: ['verify-receipt', token],
    queryFn: () => api<VerifiedReceipt>('GET', `public/receipts/verify?token=${encodeURIComponent(token)}`),
    retry: false,
    meta: { silent: true },
  });
  const limited = check.error instanceof ApiError && check.error.status === 429;
  const data = check.data;

  return (
    <main className="flex min-h-screen flex-col items-center gap-6 bg-slate-50 px-4 py-12 text-start text-slate-900">
      <Card className="w-full max-w-md">
        <h1 className="mb-4 text-2xl font-bold">{t('verifyTitle')}</h1>
        {check.isPending ? (
          <p className="text-sm text-slate-600">{t('loading')}</p>
        ) : !data ? (
          <p role="alert" className="text-red-800">{t(limited ? 'verifyLimited' : 'verifyNotFound')}</p>
        ) : (
          <>
            {data.status === 'issued' ? (
              <p role="status" className="mb-5 flex items-center gap-2 rounded-md bg-emerald-50 px-3 py-2 text-emerald-900">
                <CircleCheck aria-hidden className="size-5 shrink-0" />
                {t('verifyValid')}
              </p>
            ) : (
              <p role="status" className="mb-5 flex items-center gap-2 rounded-md bg-red-50 px-3 py-2 text-red-900">
                <CircleX aria-hidden className="size-5 shrink-0" />
                <span>
                  {t('verifyVoided')}
                  {data.replaced_by ? (
                    <>
                      {' '}
                      {t('verifyReplacedBy')}{' '}
                      <bdi dir="ltr">{data.replaced_by}</bdi>
                    </>
                  ) : null}
                </span>
              </p>
            )}
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
              {data.issuer ? <Field label={t('verifyIssuer')}>{data.issuer}</Field> : null}
              <Field label={t('receiptNumber')}>
                <bdi dir="ltr">{data.number}</bdi>
              </Field>
              <Field label={t('receivedFrom')}>{data.renter}</Field>
              <Field label={t('amount')}>{formatMoney(data.amount, locale)}</Field>
              <Field label={t('receivedOn')}>{formatDate(data.received_on, locale)}</Field>
              {data.issued_on ? <Field label={t('issuedOn')}>{formatDate(data.issued_on, locale)}</Field> : null}
            </dl>
            <p className="mt-5 text-xs text-slate-500">{t('verifyNote')}</p>
          </>
        )}
      </Card>
      <LanguageSelect />
    </main>
  );
}
