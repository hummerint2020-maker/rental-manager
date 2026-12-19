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
  const { t, locale } = useI18n();
  const me = useMe();
  const client = useQueryClient();
  const navigate = useNavigate();
  const location = useLocation();
  // Pages that sent the user here (an invitation link) get them back after sign-in.
  const back: To = (location.state as { from?: To } | null)?.from ?? '/';
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(false);
  // Sign-in with a one-time code (PLAN T12.4): the same identifier, a code instead of the password.
  const [mode, setMode] = useState<'password' | 'code'>('password');
  const [code, setCode] = useState('');
  const [codeSent, setCodeSent] = useState(false);
  const signedIn = async ({ nonce }: { nonce: string }) => {
    setNonce(nonce);
    await client.resetQueries({ queryKey: ME_KEY });
    navigate(back, { replace: true });
  };
  const login = useMutation({
    mutationFn: () => api<{ nonce: string }>('POST', 'auth/login', { identifier, password, remember }),
    onSuccess: signedIn,
    meta: { silent: true },
  });
  const sendCode = useMutation({
    mutationFn: () => api<{ sent: boolean }>('POST', 'auth/code', { identifier, locale }),
    onSuccess: () => {
      setCodeSent(true);
      setCode('');
    },
    meta: { silent: true },
  });
  const verify = useMutation({
    mutationFn: () => api<{ nonce: string }>('POST', 'auth/code/verify', { identifier, code, remember }),
    onSuccess: signedIn,
    meta: { silent: true },
  });

  if (me.isSuccess) return <Navigate to={back} replace />;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (mode === 'password') login.mutate();
    else if (codeSent) verify.mutate();
    else sendCode.mutate();
  };
  const switchTo = (next: 'password' | 'code') => {
    setMode(next);
    setCodeSent(false);
    setCode('');
    login.reset();
    sendCode.reset();
    verify.reset();
  };
  const failed = mode === 'password' ? login.error : (verify.error ?? sendCode.error);
  const error = failed instanceof ApiError && failed.message ? failed.message : t('somethingWrong');
  const pending = login.isPending || sendCode.isPending || verify.isPending;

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
          {mode === 'password' ? (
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
          ) : codeSent ? (
            <div>
              <p role="status" className="mb-3 rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-900">{t('codeSentHint')}</p>
              <Label htmlFor="code">{t('signInCode')}</Label>
              <Input
                id="code"
                inputMode="numeric"
                autoComplete="one-time-code"
                dir="ltr"
                required
                value={code}
                onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
              />
            </div>
          ) : (
            <p className="text-sm text-slate-600">{t('codeHint')}</p>
          )}
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} />
            {t('rememberMe')}
          </label>
          {failed ? (
            <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
              {error}
              {mode === 'password' && failed instanceof ApiError && failed.status === 429 ? (
                <span className="mt-1 block">{t('lockedUseCode')}</span>
              ) : null}
            </p>
          ) : null}
          <Button type="submit" disabled={pending}>
            {pending ? t('signingIn') : mode === 'code' && !codeSent ? t('sendCode') : t('signIn')}
          </Button>
          {mode === 'code' && codeSent ? (
            <Button type="button" variant="ghost" disabled={pending} onClick={() => sendCode.mutate()}>
              {t('sendNewCode')}
            </Button>
          ) : null}
          <Button type="button" variant="ghost" onClick={() => switchTo(mode === 'password' ? 'code' : 'password')}>
            {mode === 'password' ? t('useCodeInstead') : t('usePasswordInstead')}
          </Button>
        </form>
      </Card>
      <Link to="/privacy" className="text-sm text-slate-600 underline">{t('privacyLink')}</Link>
      <LanguageSelect />
    </main>
  );
}
