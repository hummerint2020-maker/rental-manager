import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { useI18n, type MessageKey } from '../i18n';
import { formatInstant } from '../me';

type Grant = {
  id: string;
  scope: 'read_only' | 'read_write';
  hours: number;
  reason: string;
  state: 'pending' | 'active' | 'expired' | 'rejected' | 'revoked' | 'lapsed';
  requested_by: string;
  requested_at: string;
  expires_at: string | null;
};

const STATES: Record<Grant['state'], MessageKey> = {
  pending: 'supportStatePending',
  active: 'supportStateActive',
  expired: 'supportStateExpired',
  rejected: 'supportStateRejected',
  revoked: 'supportStateRevoked',
  lapsed: 'supportStateLapsed',
};

/** The owner approves, rejects or revokes the platform's support access (DOMAIN §17). */
export function SupportCard() {
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const grants = useQuery({ queryKey: ['support-grants'], queryFn: () => api<Grant[]>('GET', 'support-grants') });
  const decide = useMutation({
    mutationFn: ({ id, action }: { id: string; action: 'approve' | 'reject' | 'revoke' }) =>
      api<void>('POST', `support-grants/${id}/${action}`),
    onSettled: () => client.invalidateQueries({ queryKey: ['support-grants'] }),
  });

  return (
    <Card className="flex flex-col gap-4" data-testid="support-card">
      <div>
        <h2 className="text-base font-bold">{t('supportTitle')}</h2>
        <p className="text-sm text-slate-600">{t('supportHint')}</p>
      </div>
      {grants.data?.length === 0 ? <p className="text-sm text-slate-600">{t('supportNone')}</p> : null}
      <ul className="flex flex-col gap-3">
        {(grants.data ?? []).map((grant) => (
          <li key={grant.id} className="flex flex-col gap-2 rounded-md border border-slate-200 p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-medium">
                {t(grant.scope === 'read_write' ? 'supportScopeReadWrite' : 'supportScopeReadOnly')}
                {' · '}
                {t('supportHours').replace('{hours}', String(grant.hours))}
              </span>
              <span className="text-slate-600">
                {t(STATES[grant.state]).replace('{date}', grant.expires_at ? formatInstant(grant.expires_at, locale) : '')}
              </span>
            </div>
            <p className="text-slate-700">{grant.reason}</p>
            <p className="text-xs text-slate-500">
              {t('supportRequestedBy').replace('{name}', grant.requested_by)} · {formatInstant(grant.requested_at, locale)}
            </p>
            <div className="flex flex-wrap gap-2">
              {grant.state === 'pending' ? (
                <>
                  <Button onClick={() => decide.mutate({ id: grant.id, action: 'approve' })} disabled={decide.isPending}>
                    {t('supportApprove')}
                  </Button>
                  <Button
                    variant="outline"
                    onClick={() => decide.mutate({ id: grant.id, action: 'reject' })}
                    disabled={decide.isPending}
                  >
                    {t('supportReject')}
                  </Button>
                </>
              ) : null}
              {grant.state === 'active' ? (
                <ConfirmDialog
                  trigger={<Button variant="outline">{t('supportRevoke')}</Button>}
                  title={t('supportRevokeTitle')}
                  description={t('supportRevokeHint')}
                  confirm={t('supportRevoke')}
                  cancel={t('cancel')}
                  onConfirm={() => decide.mutate({ id: grant.id, action: 'revoke' })}
                />
              ) : null}
            </div>
          </li>
        ))}
      </ul>
    </Card>
  );
}
