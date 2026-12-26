import { useQuery } from '@tanstack/react-query';
import { useParams } from 'react-router-dom';
import { CircleCheck, CircleX } from 'lucide-react';
import { api, ApiError } from '../api';
import { PublicPage } from '../components/PublicPage';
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
      <dt className="text-xs text-slate-600">{label}</dt>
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
    <PublicPage title={t('verifyTitle')}>
        {check.isPending ? (
          <p className="text-sm text-slate-600">{t('loading')}</p>
        ) : !data ? (
          <p role="alert" className="text-red-800">{t(limited ? 'verifyLimited' : 'verifyNotFound')}</p>
        ) : (
          <>
            {data.status === 'issued' ? (
              <p role="status" className="mb-5 flex items-center gap-2 rounded-lg bg-emerald-50 px-4 py-3 text-emerald-900">
                <CircleCheck aria-hidden className="size-5 shrink-0" />
                {t('verifyValid')}
              </p>
            ) : (
              <p role="status" className="mb-5 flex items-center gap-2 rounded-lg bg-red-50 px-4 py-3 text-red-900">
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
            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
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
    </PublicPage>
  );
}
