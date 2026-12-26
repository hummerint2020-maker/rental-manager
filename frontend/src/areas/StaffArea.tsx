import { Route, Routes } from 'react-router-dom';
import { AccountBlocked, NotFound } from '../pages/Screens';
import { ApprovalsPage } from '../pages/ApprovalsPage';
import { ContractDetailPage } from '../pages/ContractDetailPage';
import { ContractWizard, EditContractPage } from '../pages/ContractWizard';
import { ContractsPage } from '../pages/ContractsPage';
import { DashboardPage } from '../pages/DashboardPage';
import { DepositSettlementPage } from '../pages/DepositSettlementPage';
import { DepositsPage } from '../pages/DepositsPage';
import { ExpenseDetailPage } from '../pages/ExpenseDetailPage';
import { ExpenseFormPage } from '../pages/ExpenseFormPage';
import { ExpensesPage } from '../pages/ExpensesPage';
import { ExportCard } from '../pages/ExportCard';
import { MaintenanceDetailPage } from '../pages/MaintenanceDetailPage';
import { MaintenanceFormPage } from '../pages/MaintenanceFormPage';
import { MaintenancePage } from '../pages/MaintenancePage';
import { NewPaymentPage } from '../pages/NewPaymentPage';
import { NewRenterPage, RentersPage } from '../pages/RentersPage';
import { NewUnitPage, UnitsPage } from '../pages/UnitsPage';
import { NotificationsPage } from '../pages/NotificationsPage';
import { OwnerLayout } from '../layouts/OwnerLayout';
import { PaymentDetailPage } from '../pages/PaymentDetailPage';
import { ReceiptDetailPage } from '../pages/ReceiptDetailPage';
import { ReceiptsPage } from '../pages/ReceiptsPage';
import { RecordPaymentPage } from '../pages/RecordPaymentPage';
import { RenterDetailPage } from '../pages/RenterDetailPage';
import { ReportsPage } from '../pages/ReportsPage';
import { SettingsPage } from '../pages/SettingsPage';
import { SubmissionDetailPage } from '../pages/SubmissionDetailPage';
import { UnitDetailPage } from '../pages/UnitDetailPage';
import { canOpenSettings, type Me } from '../me';

type Current = NonNullable<Me['current']>;

/** Everything owners, managers and accountants open. */
export default function StaffArea({ data }: { data: Me & { current: Current } }) {
  if (data.current.access?.mode === 'blocked') {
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
