import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, Trash2, UserPlus } from 'lucide-react';
import { api } from '../api';
import { boot } from '../boot';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { useMe, type Role } from '../me';
import { roleLabels } from './AccountPicker';
import { AccountSettingsCard } from './AccountSettingsCard';
import { ExportCard } from './ExportCard';
import { SupportCard } from './SupportCard';

type Member = { id: string; role: Role; display_name: string; email: string | null; mobile: string | null; is_me: boolean };
type Invitation = { id: string; role: Role; email: string | null; mobile: string | null; expires_at: string };

export function SettingsPage() {
  const { t } = useI18n();
  const permissions = useMe().data?.current?.permissions ?? [];
  return (
    <section className="flex flex-col gap-6">
      <h1 className="text-2xl font-bold">{t('settings')}</h1>
      {permissions.includes('account.settings.manage') ? <AccountSettingsCard /> : null}
      {permissions.includes('account.users.manage') ? <UsersCard /> : null}
      {permissions.includes('account.support.approve') ? <SupportCard /> : null}
      {permissions.includes('account.export') ? <ExportCard /> : null}
    </section>
  );
}

function UsersCard() {
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const members = useQuery({ queryKey: ['members'], queryFn: () => api<Member[]>('GET', 'members') });
  const invitations = useQuery({ queryKey: ['invitations'], queryFn: () => api<Invitation[]>('GET', 'invitations') });
  const refresh = () => client.invalidateQueries({ queryKey: ['members'] });
  const changeRole = useMutation({
    mutationFn: ({ id, role }: { id: string; role: Role }) => api<void>('PATCH', `members/${id}`, { role }),
    onSettled: refresh,
  });
  const remove = useMutation({ mutationFn: (id: string) => api<void>('DELETE', `members/${id}`), onSuccess: refresh });
  const revoke = useMutation({
    mutationFn: (id: string) => api<void>('DELETE', `invitations/${id}`),
    onSuccess: () => client.invalidateQueries({ queryKey: ['invitations'] }),
  });
  const date = new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { dateStyle: 'medium' });

  return (
    <Card className="flex flex-col gap-6">
      <div>
        <h2 className="text-lg font-bold">{t('usersTitle')}</h2>
        <p className="text-sm text-slate-600">{t('usersHint')}</p>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-start text-sm">
          <thead className="border-b border-slate-200 text-slate-500">
            <tr>
              <th scope="col" className="py-2 pe-3 text-start font-medium">{t('name')}</th>
              <th scope="col" className="py-2 pe-3 text-start font-medium">{t('contact')}</th>
              <th scope="col" className="py-2 pe-3 text-start font-medium">{t('role')}</th>
              <th scope="col" className="py-2"><span className="sr-only">{t('remove')}</span></th>
            </tr>
          </thead>
          <tbody>
            {(members.data ?? []).map((member) => (
              <tr key={member.id} className="border-b border-slate-100 last:border-0">
                <td className="py-3 pe-3 font-medium">
                  {member.display_name}
                  {member.is_me ? (
                    <span className="ms-2 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{t('you')}</span>
                  ) : null}
                </td>
                <td className="py-3 pe-3 text-slate-600">
                  <span dir="ltr">{member.email ?? member.mobile}</span>
                </td>
                <td className="py-3 pe-3">
                  {member.is_me || member.role === 'renter' ? (
                    t(roleLabels[member.role])
                  ) : (
                    <select
                      aria-label={`${t('roleFor')} ${member.display_name}`}
                      value={member.role}
                      disabled={changeRole.isPending}
                      onChange={(event) => changeRole.mutate({ id: member.id, role: event.target.value as Role })}
                      className="min-h-9 rounded-md border border-slate-300 bg-white ps-2 pe-7"
                    >
                      <option value="owner">{t('roleOwner')}</option>
                      <option value="manager">{t('roleManager')}</option>
                      <option value="accountant">{t('roleAccountant')}</option>
                    </select>
                  )}
                </td>
                <td className="py-3 text-end">
                  {member.is_me ? null : (
                    <ConfirmDialog
                      trigger={
                        <Button variant="ghost" aria-label={`${t('remove')} ${member.display_name}`}>
                          <Trash2 className="size-4" aria-hidden />
                        </Button>
                      }
                      title={t('removeTitle')}
                      description={t('removeHint')}
                      confirm={t('remove')}
                      cancel={t('cancel')}
                      onConfirm={() => remove.mutate(member.id)}
                    />
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <InviteForm />

      <div>
        <h3 className="mb-2 font-bold">{t('pendingInvites')}</h3>
        {invitations.data?.length === 0 ? <p className="text-sm text-slate-600">{t('noPendingInvites')}</p> : null}
        <ul className="flex flex-col gap-2">
          {(invitations.data ?? []).map((invitation) => (
            <li key={invitation.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2 text-sm">
              <span dir="ltr">{invitation.email ?? invitation.mobile}</span>
              <span className="text-slate-500">
                {t('expires')}: {date.format(new Date(invitation.expires_at))}
              </span>
              <Button variant="ghost" onClick={() => revoke.mutate(invitation.id)} disabled={revoke.isPending}>
                {t('revoke')}
              </Button>
            </li>
          ))}
        </ul>
      </div>
    </Card>
  );
}

function InviteForm() {
  const { t } = useI18n();
  const client = useQueryClient();
  const [email, setEmail] = useState('');
  const [mobile, setMobile] = useState('');
  const [role, setRole] = useState<Role>('manager');
  const [link, setLink] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const invite = useMutation({
    mutationFn: () => api<{ token: string }>('POST', 'invitations', { role, email, mobile }),
    onSuccess: ({ token }) => {
      // The token rides in the fragment, so it never reaches server logs or Referer headers.
      setLink(`${window.location.origin}${boot.basePath}invite#${token}`);
      setEmail('');
      setMobile('');
      void client.invalidateQueries({ queryKey: ['invitations'] });
    },
    onError: (error) => setProblem(messageOf(error, t('somethingWrong'))),
    meta: { silent: true },
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setProblem(null);
    setLink(null);
    setCopied(false);
    if (email.trim() === '' && mobile.trim() === '') {
      setProblem(t('contactRequired'));
      return;
    }
    invite.mutate();
  };
  const copy = async () => {
    if (link === null) return;
    await navigator.clipboard.writeText(link);
    setCopied(true);
  };

  return (
    <form onSubmit={submit} className="flex flex-col gap-3 border-t border-slate-200 pt-6" noValidate>
      <div>
        <h3 className="font-bold">{t('inviteTitle')}</h3>
        <p className="text-sm text-slate-600">{t('inviteHint')}</p>
      </div>
      <div>
        <Label htmlFor="invite-role">{t('role')}</Label>
        <select
          id="invite-role"
          value={role}
          onChange={(event) => setRole(event.target.value as Role)}
          aria-describedby="invite-role-hint"
          className="mt-1 min-h-10 w-full rounded-md border border-slate-300 bg-white ps-2 pe-7 sm:w-64"
        >
          <option value="manager">{t('roleManager')}</option>
          <option value="accountant">{t('roleAccountant')}</option>
        </select>
        <p id="invite-role-hint" className="mt-1 text-xs text-slate-500">
          {t(role === 'accountant' ? 'roleAccountantHint' : 'roleManagerHint')}
        </p>
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <div>
          <Label htmlFor="invite-email">{t('email')}</Label>
          <Input id="invite-email" type="email" dir="ltr" value={email} onChange={(event) => setEmail(event.target.value)} />
        </div>
        <div>
          <Label htmlFor="invite-mobile">{t('mobile')}</Label>
          <Input id="invite-mobile" type="tel" dir="ltr" value={mobile} onChange={(event) => setMobile(event.target.value)} />
        </div>
      </div>
      {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}
      <div>
        <Button type="submit" disabled={invite.isPending}>
          <UserPlus className="size-4" aria-hidden />
          {t('createInvite')}
        </Button>
      </div>
      {link ? (
        <div className="rounded-md border border-teal-200 bg-teal-50 p-3">
          <Label htmlFor="invite-link">{t('inviteLink')}</Label>
          <div className="flex gap-2">
            <Input id="invite-link" readOnly dir="ltr" value={link} onFocus={(event) => event.target.select()} />
            <Button type="button" variant="outline" onClick={() => void copy()}>
              <Copy className="size-4" aria-hidden />
              {copied ? t('copied') : t('copy')}
            </Button>
          </div>
          <p className="mt-2 text-xs text-slate-600">{t('inviteLinkOnce')}</p>
        </div>
      ) : null}
    </form>
  );
}
