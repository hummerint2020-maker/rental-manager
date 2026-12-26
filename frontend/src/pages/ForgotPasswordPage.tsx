import { useState, type FormEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { ApiError, api, setNonce } from '../api';
import { PublicPage } from '../components/PublicPage';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { PasswordInput } from '../components/ui/password-input';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError } from '../lib/fields';
import { ME_KEY, useMe } from '../me';

/** Mirrors AcceptInvitation::MIN_PASSWORD on the server. */
const MIN_PASSWORD = 8;

/**
 * /app/forgot: an emailed code and a new password, then straight in. The page says the same whether or not the email
 * is registered, as the server does.
 */
export function ForgotPasswordPage() {
  const { t, locale } = useI18n();
  const me = useMe();
  const client = useQueryClient();
  const navigate = useNavigate();
  const typed = (useLocation().state as { identifier?: string } | null)?.identifier ?? '';
  const [identifier, setIdentifier] = useState(typed);
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [short, setShort] = useState(false);
  const send = useMutation({
    mutationFn: () => api<{ sent: boolean }>('POST', 'auth/code', { identifier, locale, for_password: true }),
    onSuccess: () => {
      setSent(true);
      setCode('');
    },
    meta: { silent: true },
  });
  const save = useMutation({
    mutationFn: () => api<{ nonce: string }>('POST', 'auth/password', { identifier, code, password, locale }),
    onSuccess: async ({ nonce }) => {
      setNonce(nonce);
      await client.resetQueries({ queryKey: ME_KEY });
      navigate('/', { replace: true });
    },
    meta: { silent: true },
  });

  if (me.isSuccess) return <Navigate to="/" replace />;

  const ask = () => {
    save.reset();
    send.mutate();
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!sent) {
      ask();
      return;
    }
    const tooShort = [...password].length < MIN_PASSWORD;
    setShort(tooShort);
    if (tooShort) return;
    send.reset();
    save.mutate();
  };
  const failed = save.error ?? send.error;
  const pending = send.isPending || save.isPending;

  return (
    <PublicPage title={t('forgotTitle')} hint={sent ? undefined : t('forgotHint')}>
      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        {sent ? (
          <p role="status" className="rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-900">
            {t('forgotSentHint')}
          </p>
        ) : null}
        <div>
          <Label htmlFor="forgot-identifier">{t('email')}</Label>
          {/* Stays in the form, so a password manager saves the new password under the right login. */}
          <Input
            id="forgot-identifier"
            type="email"
            autoComplete="username"
            dir="ltr"
            required
            readOnly={sent}
            value={identifier}
            onChange={(event) => setIdentifier(event.target.value)}
          />
        </div>
        {sent ? (
          <>
            <div>
              <Label htmlFor="forgot-code">{t('forgotCode')}</Label>
              <Input
                id="forgot-code"
                inputMode="numeric"
                autoComplete="one-time-code"
                dir="ltr"
                required
                value={code}
                onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
              />
            </div>
            <div>
              <Label htmlFor="forgot-password">{t('newPassword')}</Label>
              <PasswordInput
                id="forgot-password"
                autoComplete="new-password"
                required
                value={password}
                aria-invalid={short ? true : undefined}
                aria-describedby={short ? 'forgot-password-error' : undefined}
                onChange={(event) => {
                  setPassword(event.target.value);
                  setShort(false);
                }}
              />
              <FieldError id="forgot-password-error" message={short ? t('forgotShort') : undefined} />
            </div>
          </>
        ) : null}
        {failed ? (
          <p role="alert" className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
            {messageOf(failed, t('somethingWrong'))}
            {failed instanceof ApiError && failed.code === 'sms_unavailable' ? (
              <span className="mt-1 block">{t('forgotMobile')}</span>
            ) : null}
          </p>
        ) : null}
        <Button type="submit" disabled={pending}>
          {sent ? t('forgotSave') : t('forgotSend')}
        </Button>
        {sent ? (
          <div className="grid gap-2 sm:grid-cols-2">
            <Button type="button" variant="ghost" disabled={pending} onClick={ask}>
              {t('sendNewCode')}
            </Button>
            <Button
              type="button"
              variant="ghost"
              disabled={pending}
              onClick={() => {
                setSent(false);
                send.reset();
                save.reset();
              }}
            >
              {t('forgotOther')}
            </Button>
          </div>
        ) : null}
        <Link
          to="/login"
          className="inline-flex min-h-11 items-center self-center text-sm font-medium text-brand-700 hover:underline"
        >
          {t('backToSignIn')}
        </Link>
      </form>
    </PublicPage>
  );
}
