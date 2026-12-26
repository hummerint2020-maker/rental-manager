import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { Archive, ArchiveRestore, Eye, EyeOff, Pencil, Plus, Send, Wallet } from 'lucide-react';
import { api, ApiError, apiPage } from '../api';
import { boot } from '../boot';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { BackLink, Badge } from '../components/ui/page';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { formatDate, formatMoney, type Contract } from '../contracts';
import { formatInstantDay } from '../lib/format';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import { maskedId, partyLabels, portalLabels, type Renter } from '../renters';
import { ContractStateBadge } from './ContractsPage';
import { CreditCard } from './CreditCard';
import { LateCard } from './LateCard';
import { StatementCard } from './StatementCard';
import { NotFound } from './Screens';
import { RenterForm } from './RenterForm';

function Field({ label, children, wide = false }: { label: string; children: React.ReactNode; wide?: boolean }) {
  return (
    <div className={wide ? 'col-span-2' : undefined}>
      <dt className="text-xs text-slate-600">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  );
}

function IdNumber({ renter }: { renter: Renter }) {
  const { t } = useI18n();
  const canReveal = useMe().data?.current?.permissions.includes('renters.sensitive.view') ?? false;
  const [shown, setShown] = useState<string | null>(null);
  const reveal = useMutation({
    mutationFn: () => api<{ id_number: string }>('POST', `renters/${renter.id}/reveal-id`),
    onSuccess: ({ id_number }) => setShown(id_number),
  });
  const masked = maskedId(renter.id_number_last4);
  if (masked === null) return <Field label={t('idNumber')}>{t('noIdNumber')}</Field>;

  return (
    <Field label={t('idNumber')}>
      <span className="flex flex-wrap items-center gap-2">
        <span dir="ltr" className="font-mono">
          {shown ?? masked}
        </span>
        {canReveal ? (
          shown === null ? (
            <Button variant="outline" onClick={() => reveal.mutate()} disabled={reveal.isPending}>
              <Eye className="size-4" aria-hidden />
              {t('revealId')}
            </Button>
          ) : (
            <Button variant="outline" onClick={() => setShown(null)}>
              <EyeOff className="size-4" aria-hidden />
              {t('hideId')}
            </Button>
          )
        ) : null}
      </span>
      {canReveal && shown === null ? <span className="mt-1 block text-xs font-normal text-slate-500">{t('revealIdHint')}</span> : null}
    </Field>
  );
}

function PortalCard({ renter, onInvited }: { renter: Renter; onInvited: () => void }) {
  const { t } = useI18n();
  const canManage = useMe().data?.current?.permissions.includes('renters.manage') ?? false;
  const [link, setLink] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);
  const invite = useMutation({
    mutationFn: () => api<{ token: string }>('POST', `renters/${renter.id}/invite`),
    onSuccess: ({ token }) => {
      // The token rides in the fragment, so it never reaches server logs or Referer headers.
      setLink(`${window.location.origin}${boot.basePath}invite#${token}`);
      setCopied(false);
      onInvited();
    },
  });
  const copy = async () => {
    if (link === null) return;
    await navigator.clipboard.writeText(link);
    setCopied(true);
  };
  if (renter.portal === undefined) return null;
  const hasContact = renter.mobile !== null || renter.email !== null;
  const canInvite = canManage && renter.portal !== 'active' && !renter.archived_at;

  return (
    <Card className="flex flex-col gap-3">
      <h2 className="text-base font-bold">{t('portalAccess')}</h2>
      <p className="text-sm">{t(portalLabels[renter.portal])}</p>
      {canInvite ? (
        hasContact ? (
          <>
            <p className="text-sm text-slate-600">{t('inviteRenterHint')}</p>
            {renter.portal === 'invited' ? <p className="text-xs text-slate-500">{t('newInviteReplaces')}</p> : null}
            <div>
              <Button onClick={() => invite.mutate()} disabled={invite.isPending}>
                <Send className="size-4 rtl:-scale-x-100" aria-hidden />
                {t('createInvite')}
              </Button>
            </div>
          </>
        ) : (
          <p className="text-sm text-slate-600">{t('inviteNeedsContact')}</p>
        )
      ) : null}
      {link !== null ? (
        <div>
          <Label htmlFor="renter-invite-link">{t('inviteLink')}</Label>
          <div className="flex gap-2">
            <Input id="renter-invite-link" readOnly dir="ltr" value={link} onFocus={(event) => event.target.select()} />
            <Button type="button" variant="outline" onClick={() => void copy()}>
              {copied ? t('copied') : t('copy')}
            </Button>
          </div>
          <p className="mt-2 text-xs text-slate-600">{t('inviteLinkOnce')}</p>
        </div>
      ) : null}
    </Card>
  );
}

export function RenterDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canManage = permissions.includes('renters.manage');
  const canRecord = permissions.includes('payments.approve');
  const canSeePayments = permissions.includes('payments.view');
  const [editing, setEditing] = useState(false);
  const key = ['renter', id];
  const renter = useQuery({
    queryKey: key,
    queryFn: () => api<Renter>('GET', `renters/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const saved = (next: Renter) => {
    client.setQueryData(key, next);
    void client.invalidateQueries({ queryKey: ['renters'] });
    setEditing(false);
  };
  const refresh = () => {
    void client.invalidateQueries({ queryKey: key });
    void client.invalidateQueries({ queryKey: ['renters'] });
  };
  const archive = useMutation({ mutationFn: () => api<Renter>('POST', `renters/${id}/archive`), onSuccess: saved });
  const restore = useMutation({ mutationFn: () => api<Renter>('POST', `renters/${id}/restore`), onSuccess: saved });

  if (renter.error instanceof ApiError && renter.error.status === 404) return <NotFound />;
  if (!renter.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = renter.data;
  const contact = data.emergency_contact;

  return (
    <section className="flex flex-col gap-4">
      {canManage ? (
        <BackLink to="/renters" label={t('backToRenters')} />
      ) : null}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-xl font-bold sm:text-2xl">{data.full_name}</h1>
          {data.archived_at ? (
            <Badge>{t('archived')}</Badge>
          ) : null}
        </div>
        {(canManage || canRecord) && !editing ? (
          <div className="flex flex-wrap gap-2">
            {canRecord ? (
              <Button asChild>
                <Link to={`/renters/${id}/payment`}>
                  <Wallet className="size-4" aria-hidden />
                  {t('recordPayment')}
                </Link>
              </Button>
            ) : null}
            {canManage ? (
              <>
                <Button variant="outline" onClick={() => setEditing(true)}>
                  <Pencil className="size-4" aria-hidden />
                  {t('edit')}
                </Button>
                {data.archived_at ? (
                  <Button variant="outline" onClick={() => restore.mutate()} disabled={restore.isPending}>
                    <ArchiveRestore className="size-4" aria-hidden />
                    {t('restore')}
                  </Button>
                ) : (
                  <ConfirmDialog
                    trigger={
                      <Button variant="outline">
                        <Archive className="size-4" aria-hidden />
                        {t('archive')}
                      </Button>
                    }
                    title={t('archiveRenterTitle')}
                    description={t('archiveRenterHint')}
                    confirm={t('archive')}
                    cancel={t('cancel')}
                    onConfirm={() => archive.mutate()}
                  />
                )}
              </>
            ) : null}
          </div>
        ) : null}
      </div>

      {permissions.includes('reports.view') && !editing ? <LateCard renter={data} canRemind={canManage} /> : null}
      <Card>
        {editing ? (
          <RenterForm renter={data} onSaved={saved} onCancel={() => setEditing(false)} />
        ) : (
          <>
            <h2 className="mb-4 text-base font-bold">{t('renterProfile')}</h2>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-4 text-sm sm:grid-cols-2">
              <Field label={t('partyType')}>{t(partyLabels[data.party_type])}</Field>
              <IdNumber renter={data} />
              <Field label={t('mobile')}>
                <span dir="ltr">{data.mobile ?? '—'}</span>
              </Field>
              <Field label={t('email')}>
                <span dir="ltr">{data.email ?? '—'}</span>
              </Field>
              <Field label={t('employer')} wide>
                {data.employer ?? '—'}
              </Field>
              <Field label={t('emergencyContact')} wide>
                {contact ? (
                  <>
                    {[contact.name, contact.relation].filter(Boolean).join(' · ')}
                    {contact.mobile ? (
                      <>
                        {contact.name || contact.relation ? ' · ' : null}
                        <span dir="ltr">{contact.mobile}</span>
                      </>
                    ) : null}
                  </>
                ) : (
                  '—'
                )}
              </Field>
              {data.created_at ? <Field label={t('addedOn')}>{formatInstantDay(data.created_at, locale)}</Field> : null}
              {data.archived_at ? <Field label={t('archivedOn')}>{formatInstantDay(data.archived_at, locale)}</Field> : null}
            </dl>
          </>
        )}
      </Card>

      {permissions.includes('contracts.view') ? <RunningContracts renterId={id} canAdd={permissions.includes('contracts.manage') && !data.archived_at} /> : null}
      {canRecord ? <CreditCard renterId={id} /> : null}
      {canSeePayments ? <StatementCard renterId={id} /> : null}

      <PortalCard renter={data} onInvited={refresh} />
    </section>
  );
}

/** Where the renter lives and for how much, with the way to a new contract. */
function RunningContracts({ renterId, canAdd }: { renterId: string; canAdd: boolean }) {
  const { t, locale } = useI18n();
  const contracts = useQuery({
    queryKey: ['contracts', 'renter', renterId],
    queryFn: () => apiPage<Contract>(`contracts?renter_id=${renterId}&status=active&per_page=20`),
    retry: false,
    meta: { silent: true },
  });
  if (!contracts.data) return null;
  return (
    <Card>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-base font-bold">{t('renterContracts')}</h2>
        {canAdd ? (
          <Button variant="outline" asChild>
            <Link to={`/contracts/new?renter=${renterId}`}>
              <Plus className="size-4" aria-hidden />
              {t('newContract')}
            </Link>
          </Button>
        ) : null}
      </div>
      {contracts.data.data.length === 0 ? (
        <p className="text-sm text-slate-600">{t('noRenterContract')}</p>
      ) : (
        <ul className="-mx-2 divide-y divide-slate-100">
          {contracts.data.data.map((contract) => (
            <li key={contract.id}>
              <Link to={`/contracts/${contract.id}`} className="flex flex-wrap items-center justify-between gap-2 rounded-lg p-2 hover:bg-slate-50">
                <span className="flex flex-col text-sm">
                  <span className="font-bold">{contract.unit?.name ?? '—'}</span>
                  <span className="text-slate-600">
                    {formatDate(contract.start_date, locale)} – {formatDate(contract.end_date, locale)} · {formatMoney(contract.rent, locale)}
                  </span>
                </span>
                <ContractStateBadge state={contract.state} />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}
