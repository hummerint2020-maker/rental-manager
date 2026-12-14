import { useI18n, type Locale } from '../i18n';

export function LanguageSelect() {
  const { locale, setLocale, t } = useI18n();
  return (
    <label className="flex items-center gap-2 text-sm text-slate-700">
      <span>{t('language')}</span>
      <select
        value={locale}
        onChange={(event) => setLocale(event.target.value as Locale)}
        className="min-h-9 rounded-md border border-slate-300 bg-white ps-3 pe-8"
      >
        <option value="ar">{t('arabic')}</option>
        <option value="en">{t('english')}</option>
      </select>
    </label>
  );
}
