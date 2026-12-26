import { useEffect, useRef, useState, type ChangeEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ImagePlus, Trash2 } from 'lucide-react';
import { api, apiBlob, apiUpload } from '../api';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Problem } from '../components/ui/page';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';

type Logo = { id: string | null };
const KEY = ['settings', 'logo'];

/** The picture printed at the top of receipts, statements and reports: see it, choose another or remove it. */
export function LogoCard() {
  const { t } = useI18n();
  const client = useQueryClient();
  const files = useRef<HTMLInputElement>(null);
  const [saved, setSaved] = useState(false);
  const logo = useQuery({ queryKey: KEY, queryFn: () => api<Logo>('GET', 'settings/logo') });
  const done = (next: Logo) => {
    client.setQueryData(KEY, next);
    setSaved(next.id !== null);
  };
  const choose = useMutation({
    mutationFn: async (file: File) => {
      const document = await apiUpload<{ id: string }>('documents', file, { type: 'account_logo' });
      return api<Logo>('PUT', 'settings/logo', { document_id: document.id });
    },
    onMutate: () => {
      setSaved(false);
      remove.reset();
    },
    onSuccess: done,
    meta: { silent: true },
  });
  const remove = useMutation({
    mutationFn: () => api<Logo>('DELETE', 'settings/logo'),
    onMutate: () => {
      setSaved(false);
      choose.reset();
    },
    onSuccess: done,
    meta: { silent: true },
  });
  const pick = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (file) choose.mutate(file);
  };
  const id = logo.data?.id ?? null;
  const busy = choose.isPending || remove.isPending;

  return (
    <Card className="flex flex-col gap-4">
      <div>
        <h2 className="text-base font-bold">{t('logoTitle')}</h2>
        <p className="text-sm text-slate-600">{t('logoHint')}</p>
      </div>
      {logo.isPending ? <p className="text-sm text-slate-600">{t('loading')}</p> : null}
      {logo.isError ? <Problem>{messageOf(logo.error, t('somethingWrong'))}</Problem> : null}
      {logo.data ? (
        <div className="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
          {id ? <LogoPicture id={id} /> : null}
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="outline" disabled={busy} onClick={() => files.current?.click()}>
              <ImagePlus className="size-4" aria-hidden />
              {choose.isPending ? t('uploading') : id ? t('logoChange') : t('logoChoose')}
            </Button>
            {id ? (
              <ConfirmDialog
                trigger={
                  <Button type="button" variant="ghost" disabled={busy}>
                    <Trash2 className="size-4" aria-hidden />
                    {t('logoRemove')}
                  </Button>
                }
                title={t('logoRemoveConfirm')}
                description={t('logoRemoveHint')}
                confirm={t('logoRemove')}
                cancel={t('cancel')}
                onConfirm={() => remove.mutate()}
              />
            ) : null}
          </div>
          <input
            ref={files}
            type="file"
            className="hidden"
            accept="image/png,image/jpeg,image/webp"
            aria-label={t('logoChoose')}
            onChange={pick}
          />
        </div>
      ) : null}
      {choose.isError ? <Problem>{messageOf(choose.error, t('uploadFailed'))}</Problem> : null}
      {remove.isError ? <Problem>{messageOf(remove.error, t('somethingWrong'))}</Problem> : null}
      {saved ? (
        <p role="status" className="text-sm text-brand-700">
          {t('logoSaved')}
        </p>
      ) : null}
    </Card>
  );
}

/** The bytes come through the API like every document, so the picture shows from a local blob URL. */
function LogoPicture({ id }: { id: string }) {
  const { t } = useI18n();
  const file = useQuery({
    queryKey: ['document-file', id],
    queryFn: () => apiBlob(`documents/${id}/download`),
    staleTime: Infinity,
    meta: { silent: true },
  });
  const [url, setUrl] = useState<string | null>(null);
  const blob = file.data;
  useEffect(() => {
    if (!blob) return undefined;
    const next = URL.createObjectURL(blob);
    setUrl(next);
    return () => URL.revokeObjectURL(next);
  }, [blob]);
  return (
    <div className="flex h-24 w-48 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white p-3">
      {file.isError ? <p className="text-center text-sm text-red-700">{t('proofUnavailable')}</p> : null}
      {url ? <img src={url} alt={t('logoCurrent')} className="max-h-full max-w-full object-contain" /> : null}
    </div>
  );
}
