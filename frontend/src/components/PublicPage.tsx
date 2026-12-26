import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useI18n } from '../i18n';
import { Brand } from './Brand';
import { LanguageSelect } from './LanguageSelect';
import { Card } from './ui/card';

/** Pages opened before signing in: the app's name over one card, with privacy and language under it. */
export function PublicPage({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  const { t } = useI18n();
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-canvas px-4 py-10 text-start text-slate-900">
      <Brand className="text-xl" />
      <Card className="w-full max-w-md p-6 sm:p-8">
        <h1 className="text-xl font-bold sm:text-2xl">{title}</h1>
        {hint ? <p className="mt-1 text-sm text-slate-600">{hint}</p> : null}
        <div className="mt-6">{children}</div>
      </Card>
      <div className="flex flex-wrap items-center justify-center gap-x-6 gap-y-3">
        <LanguageSelect />
        <Link to="/privacy" className="text-sm text-slate-600 hover:underline">
          {t('privacyLink')}
        </Link>
      </div>
    </main>
  );
}
