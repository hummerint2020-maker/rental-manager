import { useI18n } from '../../i18n';
import { useOwnRenter } from '../../portal';
import { StatementCard } from '../StatementCard';

/** The renter's own statement with its CSV and PDF copies (PLAN T6.4). */
export function RenterStatementPage() {
  const { t } = useI18n();
  const renter = useOwnRenter();
  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <h1 className="text-xl font-bold sm:text-2xl">{t('statement')}</h1>
      {renter.data ? <StatementCard renterId={renter.data.id} /> : null}
      {renter.isSuccess && renter.data === null ? <p className="text-sm text-slate-600">{t('noRenterRecord')}</p> : null}
    </section>
  );
}
