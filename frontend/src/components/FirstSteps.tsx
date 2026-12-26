import { useQuery } from '@tanstack/react-query';
import { ArrowRight, Check } from 'lucide-react';
import { Link } from 'react-router-dom';
import { apiPage } from '../api';
import type { Contract } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { cn } from '../lib/utils';
import type { Renter } from '../renters';
import { Button } from './ui/button';
import { Card } from './ui/card';

/** A new account's way to its first rent: unit, renter, contract. Gone once a contract is running. */
export function FirstSteps({ units }: { units: number }) {
  const { t } = useI18n();
  const renters = useQuery({ queryKey: ['renters', 'any'], queryFn: () => apiPage<Renter>('renters?per_page=1') });
  const drafts = useQuery({ queryKey: ['contracts', 'draft', 'any'], queryFn: () => apiPage<Contract>('contracts?status=draft&per_page=1') });
  if (renters.isPending || drafts.isPending) return null;
  const draft = drafts.data?.data[0];
  const steps: { title: MessageKey; hint: MessageKey; action: MessageKey; to: string; done: boolean }[] = [
    { title: 'firstUnit', hint: 'firstUnitHint', action: 'addUnit', to: '/units/new', done: units > 0 },
    { title: 'firstRenter', hint: 'firstRenterHint', action: 'addRenter', to: '/renters/new', done: (renters.data?.meta.total ?? 0) > 0 },
    draft
      ? { title: 'firstContract', hint: 'firstDraftHint', action: 'openDraft', to: `/contracts/${draft.id}`, done: false }
      : { title: 'firstContract', hint: 'firstContractHint', action: 'newContract', to: '/contracts/new', done: false },
  ];
  const next = steps.findIndex((step) => !step.done);
  return (
    <Card className="flex flex-col gap-4">
      <div>
        <h2 className="text-lg font-bold">{t('firstSteps')}</h2>
        <p className="text-sm text-slate-600">{t('firstStepsHint')}</p>
      </div>
      <ol className="flex flex-col divide-y divide-slate-100" data-testid="first-steps">
        {steps.map((step, index) => (
          <li key={step.title} aria-current={index === next ? 'step' : undefined} className="flex flex-wrap items-center gap-x-4 gap-y-3 py-4">
            <span
              className={cn(
                'grid size-9 shrink-0 place-items-center rounded-full text-sm font-bold',
                step.done ? 'bg-emerald-50 text-emerald-800' : index === next ? 'bg-brand-700 text-white' : 'bg-slate-100 text-slate-600',
              )}
            >
              {step.done ? <Check className="size-5" aria-label={t('stepDone')} /> : index + 1}
            </span>
            <span className="flex min-w-0 flex-1 basis-48 flex-col">
              <span className="font-bold text-slate-900">{t(step.title)}</span>
              <span className="text-sm text-slate-600">{t(step.hint)}</span>
            </span>
            {index === next ? (
              <Button asChild className="ms-13 sm:ms-0">
                <Link to={step.to}>
                  {t(step.action)}
                  <ArrowRight className="size-4 rtl:-scale-x-100" aria-hidden />
                </Link>
              </Button>
            ) : null}
          </li>
        ))}
      </ol>
    </Card>
  );
}
