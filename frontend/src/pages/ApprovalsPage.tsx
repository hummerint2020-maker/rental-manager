import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { BadgeCheck, TriangleAlert } from 'lucide-react';
import { apiPage } from '../api';
import { ListBody } from '../components/ListBody';
import { Filters } from '../components/ui/filters';
import { Label } from '../components/ui/label';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
import { Select } from '../components/ui/select';
import { formatDate, formatMoney } from '../contracts';
import { useMe } from '../me';
import { useI18n } from '../i18n';
import { useListParams } from '../lib/list';
import { methodLabels } from '../payments';
import {
  SUBMISSION_STATUSES,
  submissionStatusLabels,
  submissionStatusTones,
  type Submission,
  type SubmissionStatus,
} from '../submissions';

export function SubmissionBadge({ status }: { status: SubmissionStatus }) {
  const { t } = useI18n();
  return <Badge tone={submissionStatusTones[status]}>{t(submissionStatusLabels[status])}</Badge>;
}

/** The approvals queue (PLAN T6.3): payments renters reported, waiting ones first by default. */
export function ApprovalsPage() {
  const canApprove = useMe().data?.current?.permissions.includes('payments.approve') ?? false;
  const { t, locale } = useI18n();
  // No filter in the address means the queue: reports waiting for a decision.
  const list = useListParams(['status'], { status: 'pending' });
  const submissions = useQuery({
    queryKey: ['submissions', list.query],
    queryFn: () => apiPage<Submission>(`submissions?${list.query}`),
    placeholderData: keepPreviousData,
  });

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('approvals')} hint={t(canApprove ? 'approvalsHint' : 'approvalsReadHint')} />
      <Filters active={list.active}>
        <div>
          <Label htmlFor="approvals-status">{t('submissionStatus')}</Label>
          <Select id="approvals-status" value={list.get('status')} onChange={(event) => list.set('status', event.target.value)}>
            {SUBMISSION_STATUSES.map((value) => (
              <option key={value} value={value}>
                {t(submissionStatusLabels[value])}
              </option>
            ))}
            <option value="all">{t('allSubmissions')}</option>
          </Select>
        </div>
      </Filters>

      <ListBody
        result={submissions.data}
        failed={submissions.isError}
        list={list}
        empty={{ icon: BadgeCheck, title: t('noPendingSubmissions') }}
      >
        {(submission) => (
          <ListRow
            key={submission.id}
            to={`/approvals/${submission.id}`}
            title={submission.renter?.name ?? '—'}
            meta={
              <>
                {formatDate(submission.paid_on, locale)} · {t(methodLabels[submission.method])}
                {submission.reference ? (
                  <>
                    {' · '}
                    <span dir="ltr">{submission.reference}</span>
                  </>
                ) : null}
                {submission.duplicate ? (
                  <span className="flex items-center gap-1 font-bold text-amber-800">
                    <TriangleAlert className="size-4" aria-hidden />
                    {t('possibleDuplicate')}
                  </span>
                ) : null}
              </>
            }
            value={formatMoney(submission.amount, locale)}
            badge={<SubmissionBadge status={submission.status} />}
          />
        )}
      </ListBody>
    </section>
  );
}
