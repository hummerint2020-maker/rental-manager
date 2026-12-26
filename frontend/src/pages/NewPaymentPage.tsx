import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { UserPlus, Users } from 'lucide-react';
import { Link } from 'react-router-dom';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Filters } from '../components/ui/filters';
import { Badge, EmptyState, List, ListRow, ListSkeleton, PageHeader } from '../components/ui/page';
import { formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { useTenancies } from '../lib/tenancies';
import { useMe } from '../me';
import type { Renter } from '../renters';
import { overdueByRenter, useOverdue } from './RentersPage';

/** /payments/new: who paid? Late renters come first, since most payments recorded by hand are theirs. */
export function NewPaymentPage() {
  const { t, locale } = useI18n();
  const current = useMe().data?.current;
  const permissions = current?.permissions ?? [];
  const currency = current?.currency ?? 'EGP';
  const [q, setQ] = useState('');
  const renters = useQuery({
    queryKey: ['renters', 'payer', q],
    queryFn: () => apiPage<Renter>(`renters?per_page=100${q ? `&q=${encodeURIComponent(q)}` : ''}`),
    placeholderData: keepPreviousData,
  });
  const tenancies = useTenancies(permissions.includes('contracts.view'));
  const late = overdueByRenter(useOverdue(permissions.includes('reports.view')));
  const rows = [...(renters.data?.data ?? [])]
    .filter((renter) => renter.archived_at === null)
    .sort((a, b) => (late.get(b.id) ?? 0) - (late.get(a.id) ?? 0));

  return (
    <section className="flex max-w-3xl flex-col gap-4">
      <PageHeader title={t('recordPayment')} back={{ to: '/', label: t('home') }} hint={t('whoPaid')} />
      <Filters active={0} search={{ id: 'payer-search', label: t('searchRenters'), value: q, onSearch: setQ }} />
      {!renters.data ? (
        <Card className="p-0 sm:p-0">
          {renters.isError ? <p className="p-6 text-sm text-slate-600">{t('somethingWrong')}</p> : <ListSkeleton />}
        </Card>
      ) : rows.length === 0 ? (
        <Card className="p-0 sm:p-0">
          <EmptyState icon={Users} title={q ? t('noMatches') : t('noRenters')} hint={q ? undefined : t('noRentersHint')}>
            {q || !permissions.includes('renters.manage') ? null : (
              <Button asChild>
                <Link to="/renters/new">
                  <UserPlus className="size-4" aria-hidden />
                  {t('addRenter')}
                </Link>
              </Button>
            )}
          </EmptyState>
        </Card>
      ) : (
        <List>
          {rows.map((renter) => {
            const owed = late.get(renter.id) ?? 0;
            const units = tenancies.ofRenter(renter.id).map((contract) => contract.unit?.name).filter(Boolean);
            return (
              <ListRow
                key={renter.id}
                to={`/renters/${renter.id}/payment`}
                title={renter.full_name}
                meta={units.length > 0 ? units.join('، ') : undefined}
                value={owed > 0 ? <span className="text-red-800">{formatMoney({ amount: owed, currency }, locale)}</span> : undefined}
                badge={owed > 0 ? <Badge tone="bad">{t('late')}</Badge> : undefined}
              />
            );
          })}
        </List>
      )}
    </section>
  );
}
