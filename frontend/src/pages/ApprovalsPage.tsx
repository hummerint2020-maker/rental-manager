import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, TriangleAlert } from 'lucide-react';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { methodLabels } from '../payments';
import {
  SUBMISSION_STATUSES,
  submissionStatusLabels,
  submissionStatusTones,
  type Submission,
  type SubmissionStatus,
} from '../submissions';

const PER_PAGE = 25;

export function SubmissionBadge({ status }: { status: SubmissionStatus }) {
  const { t } = useI18n();
  return (
    <span className={`rounded px-2 py-0.5 text-xs font-medium ${submissionStatusTones[status]}`}>
      {t(submissionStatusLabels[status])}
    </span>
  );
}

/** The approvals queue (PLAN T6.3): payments renters reported, waiting ones first by default. */
export function ApprovalsPage() {
  const { t, locale } = useI18n();
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  // No filter in the address means the queue: reports waiting for a decision.
  const status = params.get('status') ?? 'pending';
  const query = new URLSearchParams();
  if (status !== 'all') query.set('status', status);
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const submissions = useQuery({
    queryKey: ['submissions', query.toString()],
    queryFn: () => apiPage<Submission>(`submissions?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const total = submissions.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('approvals')}</h1>
      <Card className="p-4 sm:max-w-xs">
        <Label htmlFor="approvals-status">{t('submissionStatus')}</Label>
        <Select
          id="approvals-status"
          value={status}
          onChange={(event) => setParams(new URLSearchParams({ status: event.target.value }))}
        >
          {SUBMISSION_STATUSES.map((value) => (
            <option key={value} value={value}>
              {t(submissionStatusLabels[value])}
            </option>
          ))}
          <option value="all">{t('allSubmissions')}</option>
        </Select>
      </Card>

      <Card className="p-0">
        {submissions.data && submissions.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{status === 'pending' ? t('noPendingSubmissions') : t('noSubmissions')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(submissions.data?.data ?? []).map((submission) => (
              <li key={submission.id}>
                <Link
                  to={`/approvals/${submission.id}`}
                  className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                >
                  <span className="flex flex-col">
                    <span className="font-medium">
                      {submission.renter?.name ?? '—'} · {formatMoney(submission.amount, locale)}
                    </span>
                    <span className="text-xs text-slate-500">
                      {formatDate(submission.paid_on, locale)} · {t(methodLabels[submission.method])}
                      {submission.reference ? (
                        <>
                          {' · '}
                          <span dir="ltr">{submission.reference}</span>
                        </>
                      ) : null}
                    </span>
                  </span>
                  <span className="flex items-center gap-2">
                    {submission.duplicate ? (
                      <span className="flex items-center gap-1 text-xs font-medium text-amber-800">
                        <TriangleAlert className="size-4" aria-hidden />
                        {t('possibleDuplicate')}
                      </span>
                    ) : null}
                    <SubmissionBadge status={submission.status} />
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={page <= 1} onClick={() => goTo(page - 1)}>
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button variant="outline" disabled={page >= pages} onClick={() => goTo(page + 1)}>
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}
    </section>
  );
}
