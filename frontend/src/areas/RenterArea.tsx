import { Route, Routes } from 'react-router-dom';
import type { Me } from '../me';
import { MaintenanceDetailPage } from '../pages/MaintenanceDetailPage';
import { MaintenanceFormPage } from '../pages/MaintenanceFormPage';
import { MaintenancePage } from '../pages/MaintenancePage';
import { NotFound } from '../pages/Screens';
import { NotificationsPage } from '../pages/NotificationsPage';
import { RenterDocumentsPage } from '../pages/renter/RenterDocumentsPage';
import { RenterEditSubmissionPage, RenterSubmitPage } from '../pages/renter/RenterSubmitPage';
import { RenterHomePage } from '../pages/renter/RenterHomePage';
import { RenterLayout } from '../layouts/RenterLayout';
import { RenterPaymentsPage } from '../pages/renter/RenterPaymentsPage';
import { RenterStatementPage } from '../pages/renter/RenterStatementPage';
import { RenterSubmissionPage } from '../pages/renter/RenterSubmissionPage';

type Current = NonNullable<Me['current']>;

/** Everything a renter opens, in a file of its own so a renter never downloads the staff pages. */
export default function RenterArea({ data }: { data: Me & { current: Current } }) {
  if (data.current.access?.mode === 'blocked') {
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
