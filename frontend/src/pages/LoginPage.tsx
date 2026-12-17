import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, Navigate, useLocation, useNavigate, type To } from 'react-router-dom';
import { ApiError, api, setNonce } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { LanguageSelect } from '../components/LanguageSelect';
import { useI18n } from '../i18n';
import { ME_KEY, useMe } from '../me';

export function LoginPage() {
  const { t } = useI18n();
  const me = useMe();
  const client = useQueryClient();
  const navigate = useNavigate();
  const location = useLocation();
  // Pages that sent the user here (an invitation link) get them back after sign-in.
  const back: To = (location.state as { from?: To } | null)?.from ?? '/';
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(false);
  const login = useMutation({
    mutationFn: () => api<{ nonce: string }>('POST', 'auth/login', { identifier, password, remember }),
    onSuccess: async ({ nonce }) => {
      setNonce(nonce);
      await client.resetQueries({ queryKey: ME_KEY });
      navigate(back, { replace: true });
    },
    meta: { silent: true },
  });

  if (me.isSuccess) return <Navigate to={back} replace />;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    login.mutate();
  };
  const error = login.error instanceof ApiError && login.error.message ? login.error.message : t('somethingWrong');

  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-slate-50 px-4 py-12 text-start text-slate-900">
      <Card className="w-full max-w-sm">
        <h1 className="mb-6 text-2xl font-bold">{t('signInTitle')}</h1>
        <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
          <div>
            <Label htmlFor="identifier">{t('identifier')}</Label>
            <Input
              id="identifier"
              autoComplete="username"
              dir="auto"
              required
              value={identifier}
              onChange={(event) => setIdentifier(event.target.value)}
            />
          </div>
          <div>
            <Label htmlFor="password">{t('password')}</Label>
            <Input
              id="password"
              type="password"
              autoComplete="current-password"
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          </div>
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} />
            {t('rememberMe')}
          </label>
          {login.isError ? (
            <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{error}</p>
          ) : null}
          <Button type="submit" disabled={login.isPending}>{login.isPending ? t('signingIn') : t('signIn')}</Button>
        </form>
      </Card>
      <Link to="/privacy" className="text-sm text-slate-600 underline">{t('privacyLink')}</Link>
      <LanguageSelect />
    </main>
  );
}
