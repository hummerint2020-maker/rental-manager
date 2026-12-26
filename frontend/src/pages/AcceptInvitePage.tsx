import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { CircleCheck } from 'lucide-react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { ApiError, api } from '../api';
import { PasswordInput } from '../components/ui/password-input';
import { PublicPage } from '../components/PublicPage';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { ME_KEY, useMe } from '../me';
import { Loading } from './Screens';

/** /app/invite#<token>: a signed-in user joins with their login; a guest creates one (PLAN T2.4). */
export function AcceptInvitePage() {
  const { t } = useI18n();
  const location = useLocation();
  const navigate = useNavigate();
  const client = useQueryClient();
  const me = useMe();
  const token = location.hash.replace(/^#/, '');
  const [displayName, setDisplayName] = useState('');
  const [password, setPassword] = useState('');
  const signedIn = me.isSuccess;
  const accept = useMutation({
    mutationFn: () =>
      api<{ membership_id: string }>(
        'POST',
        'invitations/accept',
        signedIn ? { token } : { token, password, display_name: displayName },
      ),
    onSuccess: async () => {
      if (signedIn) {
        await client.resetQueries({ queryKey: ME_KEY });
        navigate('/', { replace: true });
      }
    },
    meta: { silent: true },
  });

  if (me.isPending) return <Loading />;
  const submit = (event: FormEvent) => {
    event.preventDefault();
    accept.mutate();
  };
  const signInFirst = accept.error instanceof ApiError && accept.error.code === 'sign_in_required';
  const from = { pathname: '/invite', hash: location.hash };

  return (
    <PublicPage title={t('acceptTitle')}>
        {token === '' ? (
          <p role="alert" className="text-red-800">{t('inviteMissing')}</p>
        ) : accept.isSuccess && !signedIn ? (
          <div className="flex flex-col gap-4">
            <p role="status" className="flex items-start gap-2 text-slate-700">
              <CircleCheck className="mt-0.5 size-5 shrink-0 text-emerald-600" aria-hidden />
              {t('joined')}
            </p>
            <Button asChild>
              <Link to="/login">{t('signIn')}</Link>
            </Button>
          </div>
        ) : (
          <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
            <p className="text-slate-600">{signedIn ? t('acceptSignedIn') : t('acceptGuest')}</p>
            {signedIn ? null : (
              <>
                <div>
                  <Label htmlFor="display-name">{t('displayName')}</Label>
                  <Input id="display-name" autoComplete="name" value={displayName} onChange={(event) => setDisplayName(event.target.value)} />
                </div>
                <div>
                  <Label htmlFor="new-password">{t('newPassword')}</Label>
                  <PasswordInput
                    id="new-password"
                    autoComplete="new-password"
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                  />
                </div>
              </>
            )}
            {accept.isError ? (
              <p role="alert" className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
                {messageOf(accept.error, t('somethingWrong'))}{' '}
                {signInFirst ? (
                  <Link to="/login" state={{ from }} className="font-medium underline">{t('signIn')}</Link>
                ) : null}
              </p>
            ) : null}
            <Button type="submit" disabled={accept.isPending}>{t('join')}</Button>
          </form>
        )}
    </PublicPage>
  );
}
