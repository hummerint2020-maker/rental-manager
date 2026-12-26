import { Link } from 'react-router-dom';
import { Brand } from '../components/Brand';
import { Card } from '../components/ui/card';
import { LanguageSelect } from '../components/LanguageSelect';
import { useI18n, type MessageKey } from '../i18n';

/** Shown on the page until the text has had its legal review (PLAN T11.5); not translated on purpose. */
export const PRIVACY_REVIEW_MARKER = '[AHMED: legal review under Egyptian Law 151/2020]';

const SECTIONS: [MessageKey, MessageKey][] = [
  ['privacyCollectTitle', 'privacyCollectBody'],
  ['privacyUseTitle', 'privacyUseBody'],
  ['privacyShareTitle', 'privacyShareBody'],
  ['privacyKeepTitle', 'privacyKeepBody'],
  ['privacyRightsTitle', 'privacyRightsBody'],
  ['privacyContactTitle', 'privacyContactBody'],
];

/** Public privacy policy (PLAN T11.5): a placeholder draft until Ahmed's legal review. */
export function PrivacyPage() {
  const { t } = useI18n();
  return (
    <main className="flex min-h-screen flex-col items-center gap-6 bg-canvas px-4 py-12 text-start text-slate-900">
      <Brand className="text-xl" />
      <Card className="w-full max-w-2xl">
        <h1 className="mb-4 text-xl font-bold sm:text-2xl">{t('privacyTitle')}</h1>
        <p role="note" className="mb-6 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
          {t('privacyDraft')} <span dir="ltr">{PRIVACY_REVIEW_MARKER}</span>
        </p>
        {SECTIONS.map(([title, body]) => (
          <section key={title} className="mb-5">
            <h2 className="mb-1 text-base font-bold">{t(title)}</h2>
            <p className="text-sm leading-7 text-slate-700">{t(body)}</p>
          </section>
        ))}
        <Link to="/login" className="text-sm font-medium text-brand-700 underline">
          {t('backToSignIn')}
        </Link>
      </Card>
      <LanguageSelect />
    </main>
  );
}
