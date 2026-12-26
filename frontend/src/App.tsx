import { useEffect } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { ApiError, currentAccount, setAccount } from './api';
import { toLocale, useI18n } from './i18n';
import { OwnerLayout } from './layouts/OwnerLayout';
import { RenterLayout } from './layouts/RenterLayout';
import { canOpenSettings, ME_KEY, useMe } from './me';
import { AccountPicker, NoAccess } from './pages/AccountPicker';
import { AcceptInvitePage } from './pages/AcceptInvitePage';
import { LoginPage } from './pages/LoginPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { VerifyReceiptPage } from './pages/VerifyReceiptPage';
import { SettingsPage } from './pages/SettingsPage';
import { ExportCard } from './pages/ExportCard';
import { UnitDetailPage } from './pages/UnitDetailPage';
import { ContractDetailPage } from './pages/ContractDetailPage';
import { ContractsPage } from './pages/ContractsPage';
import { ContractWizard, EditContractPage } from './pages/ContractWizard';
import { RenterDetailPage } from './pages/RenterDetailPage';
import { NewRenterPage, RentersPage } from './pages/RentersPage';
import { ApprovalsPage } from './pages/ApprovalsPage';
import { PaymentDetailPage } from './pages/PaymentDetailPage';
import { SubmissionDetailPage } from './pages/SubmissionDetailPage';
import { RecordPaymentPage } from './pages/RecordPaymentPage';
import { ReceiptDetailPage } from './pages/ReceiptDetailPage';
import { ReceiptsPage } from './pages/ReceiptsPage';
import { DepositsPage } from './pages/DepositsPage';
import { DepositSettlementPage } from './pages/DepositSettlementPage';
import { ExpenseDetailPage } from './pages/ExpenseDetailPage';
import { ExpenseFormPage } from './pages/ExpenseFormPage';
import { ExpensesPage } from './pages/ExpensesPage';
import { MaintenanceDetailPage } from './pages/MaintenanceDetailPage';
import { MaintenanceFormPage } from './pages/MaintenanceFormPage';
import { MaintenancePage } from './pages/MaintenancePage';
import { NewPaymentPage } from './pages/NewPaymentPage';
import { NotificationsPage } from './pages/NotificationsPage';
import { NewUnitPage, UnitsPage } from './pages/UnitsPage';
import { AccountBlocked, Failed, Loading, NotFound } from './pages/Screens';
import { DashboardPage } from './pages/DashboardPage';
import { ReportsPage } from './pages/ReportsPage';
import { RenterDocumentsPage } from './pages/renter/RenterDocumentsPage';
import { RenterHomePage } from './pages/renter/RenterHomePage';
import { RenterPaymentsPage } from './pages/renter/RenterPaymentsPage';
import { RenterStatementPage } from './pages/renter/RenterStatementPage';
import { RenterSubmissionPage } from './pages/renter/RenterSubmissionPage';
import { RenterEditSubmissionPage, RenterSubmitPage } from './pages/renter/RenterSubmitPage';
import { useQueryClient } from '@tanstack/react-query';

export function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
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

  const blocked = data.current.access?.mode === 'blocked';
  if (data.current.role === 'renter' && blocked) {
    // DOMAIN §3: a blocked account leaves renters their own receipts and statement only.
    return (
      <RenterLayout me={data}>
        <Routes>
          <Route path="/" element={<RenterStatementPage />} />
          <Route path="/statement" element={<RenterStatementPage />} />
          <Route path="*" element={<NotFound />} />
        </Routes>
      </RenterLayout>
    );
  }
  if (blocked) {
    return (
      <OwnerLayout me={data}>
        <AccountBlocked
          message={data.current.access?.banner?.message ?? ''}
          canExport={data.current.permissions.includes('account.export')}
        />
        {data.current.permissions.includes('account.export') ? (
          <div className="mt-6">
            <ExportCard />
          </div>
        ) : null}
      </OwnerLayout>
    );
  }
  if (data.current.role === 'renter') {
    return (
      <RenterLayout me={data}>
        <Routes>
          <Route path="/" element={<RenterHomePage me={data} />} />
          {data.current.permissions.includes('payments.submit') ? (
            <>
              <Route path="/pay" element={<RenterSubmitPage />} />
              <Route path="/payments/:id/edit" element={<RenterEditSubmissionPage />} />
            </>
          ) : null}
          <Route path="/payments" element={<RenterPaymentsPage />} />
          <Route path="/payments/:id" element={<RenterSubmissionPage />} />
          <Route path="/statement" element={<RenterStatementPage />} />
          <Route path="/documents" element={<RenterDocumentsPage />} />
          {data.current.permissions.includes('maintenance.view') ? (
            <>
              <Route path="/maintenance" element={<MaintenancePage />} />
              {data.current.permissions.includes('maintenance.create') ? (
                <Route path="/maintenance/new" element={<MaintenanceFormPage />} />
              ) : null}
              <Route path="/maintenance/:id" element={<MaintenanceDetailPage />} />
            </>
          ) : null}
          {data.current.permissions.includes('notifications.view') ? (
            <Route path="/notifications" element={<NotificationsPage />} />
          ) : null}
          <Route path="*" element={<NotFound />} />
        </Routes>
      </RenterLayout>
    );
  }
  return (
    <OwnerLayout me={data}>
      <Routes>
        <Route path="/" element={<DashboardPage canView={data.current.permissions.includes('reports.view')} />} />
        {data.current.permissions.includes('units.view') ? (
          <>
            <Route path="/units" element={<UnitsPage />} />
            {data.current.permissions.includes('units.manage') ? <Route path="/units/new" element={<NewUnitPage />} /> : null}
            <Route path="/units/:id" element={<UnitDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('renters.view') ? (
          <>
            <Route path="/renters" element={<RentersPage />} />
            {data.current.permissions.includes('renters.manage') ? (
              <Route path="/renters/new" element={<NewRenterPage />} />
            ) : null}
            <Route path="/renters/:id" element={<RenterDetailPage />} />
            {data.current.permissions.includes('payments.approve') ? (
              <>
                <Route path="/payments/new" element={<NewPaymentPage />} />
                <Route path="/renters/:id/payment" element={<RecordPaymentPage />} />
              </>
            ) : null}
          </>
        ) : null}
        {data.current.permissions.includes('payments.view') ? (
          <>
            <Route path="/payments/:id" element={<PaymentDetailPage />} />
            <Route path="/approvals" element={<ApprovalsPage />} />
            <Route path="/approvals/:id" element={<SubmissionDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('receipts.view') ? (
          <>
            <Route path="/receipts" element={<ReceiptsPage />} />
            <Route path="/receipts/:id" element={<ReceiptDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('deposits.view') ? (
          <>
            <Route path="/deposits" element={<DepositsPage />} />
            <Route path="/deposit-settlements/:id" element={<DepositSettlementPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('expenses.view') ? (
          <>
            <Route path="/expenses" element={<ExpensesPage />} />
            {data.current.permissions.includes('expenses.manage') ? (
              <>
                <Route path="/expenses/new" element={<ExpenseFormPage />} />
                <Route path="/expenses/:id/edit" element={<ExpenseFormPage />} />
              </>
            ) : null}
            <Route path="/expenses/:id" element={<ExpenseDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('maintenance.view') ? (
          <>
            <Route path="/maintenance" element={<MaintenancePage />} />
            {data.current.permissions.includes('maintenance.create') ? (
              <Route path="/maintenance/new" element={<MaintenanceFormPage />} />
            ) : null}
            <Route path="/maintenance/:id" element={<MaintenanceDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('contracts.view') ? (
          <>
            <Route path="/contracts" element={<ContractsPage />} />
            {data.current.permissions.includes('contracts.manage') ? (
              <>
                <Route path="/contracts/new" element={<ContractWizard />} />
                <Route path="/contracts/:id/edit" element={<EditContractPage />} />
              </>
            ) : null}
            <Route path="/contracts/:id" element={<ContractDetailPage />} />
          </>
        ) : null}
        {data.current.permissions.includes('reports.view') ? (
          <Route
            path="/reports"
            element={<ReportsPage canSeeStatements={data.current.permissions.includes('payments.view')} />}
          />
        ) : null}
        {canOpenSettings(data.current.permissions) ? (
          <Route path="/settings" element={<SettingsPage />} />
        ) : null}
        {data.current.permissions.includes('notifications.view') ? (
          <Route path="/notifications" element={<NotificationsPage />} />
        ) : null}
        <Route path="*" element={<NotFound />} />
      </Routes>
    </OwnerLayout>
  );
}
