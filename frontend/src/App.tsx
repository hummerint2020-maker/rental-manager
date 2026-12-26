import { Suspense, useEffect } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { ApiError, currentAccount, setAccount } from './api';
import { RenterArea, StaffArea, rememberArea } from './lib/areas';
import { toLocale, useI18n } from './i18n';
import { ME_KEY, useMe } from './me';
import { AccountPicker, NoAccess } from './pages/AccountPicker';
import { AcceptInvitePage } from './pages/AcceptInvitePage';
import { ForgotPasswordPage } from './pages/ForgotPasswordPage';
import { LoginPage } from './pages/LoginPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { VerifyReceiptPage } from './pages/VerifyReceiptPage';
import { Failed, Loading } from './pages/Screens';
import { useQueryClient } from '@tanstack/react-query';

export function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/forgot" element={<ForgotPasswordPage />} />
      <Route path="/invite" element={<AcceptInvitePage />} />
      <Route path="/privacy" element={<PrivacyPage />} />
      <Route path="/verify/:token" element={<VerifyReceiptPage />} />
      <Route path="*" element={<Guarded />} />
    </Routes>
  );
}

/** Every page but /login needs a signed-in user and a chosen account (GET /me answers both). */
function Guarded() {
  const me = useMe();
  const client = useQueryClient();
  const { setLocale } = useI18n();
  const accountLocale = me.data?.current?.locale;
  const staleAccount = me.error instanceof ApiError && me.error.code === 'account_not_found' && currentAccount() !== null;

  useEffect(() => {
    if (accountLocale) setLocale(toLocale(accountLocale));
  }, [accountLocale, setLocale]);

  const chosen = me.data?.current?.account_id ?? null;
  useEffect(() => {
    if (chosen) setAccount(chosen);
  }, [chosen]);

  const role = me.data?.current?.role;
  useEffect(() => {
    if (role) rememberArea(role);
  }, [role]);

  useEffect(() => {
    // The remembered account is gone (membership removed): forget it and ask /me again.
    if (staleAccount) {
      setAccount(null);
      void client.resetQueries({ queryKey: ME_KEY });
    }
  }, [staleAccount, client]);

  if (me.isPending || staleAccount) return <Loading />;
  if (me.isError) {
    if (me.error instanceof ApiError && me.error.status === 401) return <Navigate to="/login" replace />;
    return <Failed error={me.error} />;
  }
  const data = me.data;
  if (data.memberships.length === 0) return <NoAccess />;
  if (data.current === null) return <AccountPicker me={data} />;

  // The two areas are separate files; the last one opened is fetched early, so this rarely waits (see lib/areas).
  const Area = data.current.role === 'renter' ? RenterArea : StaffArea;
  return (
    <Suspense fallback={<Loading />}>
      <Area data={{ ...data, current: data.current }} />
    </Suspense>
  );
}
