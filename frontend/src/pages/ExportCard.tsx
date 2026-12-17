import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, FileArchive } from 'lucide-react';
import { api, apiDownload } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { useI18n, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { formatInstant } from '../me';

type DataExport = {
  id: string;
  state: 'pending' | 'failed' | 'ready' | 'expired';
  include_documents: boolean;
  size_bytes: number | null;
  requested_at: string;
  expires_at: string | null;
};

const STATES: Record<DataExport['state'], MessageKey> = {
  pending: 'exportStatePending',
  failed: 'exportStateFailed',
  ready: 'exportStateReady',
  expired: 'exportStateExpired',
};

function size(bytes: number): string {
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** The owner takes all the account's data out as a ZIP of CSVs (PLAN T9.5), also while read-only or blocked. */
export function ExportCard() {
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const [documents, setDocuments] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const exports = useQuery({
    queryKey: ['exports'],
    queryFn: () => api<DataExport[]>('GET', 'exports'),
    refetchInterval: (query) => (query.state.data?.some((item) => item.state === 'pending') ? 5000 : false),
  });
  const refresh = () => client.invalidateQueries({ queryKey: ['exports'] });
  const request = useMutation({
    mutationFn: () => api<DataExport>('POST', 'exports', { include_documents: documents }),
    onSuccess: () => setProblem(null),
    onError: (error) => setProblem(messageOf(error, t('somethingWrong'))),
    onSettled: refresh,
    meta: { silent: true },
  });
  const download = useMutation({
    mutationFn: (id: string) => apiDownload(`exports/${id}/download`, 'rental-manager-export.zip'),
    onError: (error) => setProblem(messageOf(error, t('somethingWrong'))),
    onSettled: refresh,
    meta: { silent: true },
  });
  const busy = exports.data?.some((item) => item.state === 'pending') ?? false;

  return (
    <Card className="flex flex-col gap-4" data-testid="export-card">
      <div>
        <h2 className="text-lg font-bold">{t('exportTitle')}</h2>
        <p className="text-sm text-slate-600">{t('exportHint')}</p>
      </div>
      <label className="flex min-h-11 items-center gap-3 text-sm">
        <input
          type="checkbox"
          className="size-4 accent-teal-700"
          checked={documents}
          onChange={(event) => setDocuments(event.target.checked)}
        />
        {t('exportIncludeDocuments')}
      </label>
      {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}
      <div>
        <Button onClick={() => request.mutate()} disabled={busy || request.isPending}>
          <FileArchive className="size-4" aria-hidden />
          {t('exportRequest')}
        </Button>
      </div>
      {(exports.data ?? []).length > 0 ? (
        <ul className="flex flex-col gap-2">
          {(exports.data ?? []).map((item) => (
            <li
              key={item.id}
              className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2 text-sm"
            >
              <span>
                {formatInstant(item.requested_at, locale)}
                {item.include_documents ? ` · ${t('exportWithDocuments')}` : ''}
              </span>
              <span className="text-slate-600">
                {t(STATES[item.state]).replace('{date}', item.expires_at ? formatInstant(item.expires_at, locale) : '')}
                {item.state === 'ready' && item.size_bytes !== null ? ` · ${size(item.size_bytes)}` : ''}
              </span>
              {item.state === 'ready' ? (
                <Button variant="outline" onClick={() => download.mutate(item.id)} disabled={download.isPending}>
                  <Download className="size-4" aria-hidden />
                  {t('exportDownload')}
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
    </Card>
  );
}
