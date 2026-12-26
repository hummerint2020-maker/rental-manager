import { useEffect, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Download, RotateCw, ZoomIn, ZoomOut } from 'lucide-react';
import { apiBlob, apiDownload } from '../api';
import { useI18n } from '../i18n';
import { Button } from './ui/button';

const ZOOMS = [0.5, 0.75, 1, 1.5, 2, 3];

/**
 * One proof file of a payment report, or an expense invoice when a name is given: a picture with zoom and rotate, or a download button for a PDF. The bytes come
 * through the API (the same nonce and account header as every call), so the picture shows from a local blob URL.
 */
export function ProofViewer({ documentId, index, name }: { documentId: string; index: number; name?: string }) {
  const { t } = useI18n();
  const file = useQuery({
    queryKey: ['document-file', documentId],
    queryFn: () => apiBlob(`documents/${documentId}/download`),
    staleTime: Infinity,
    meta: { silent: true },
  });
  const [url, setUrl] = useState<string | null>(null);
  const [zoom, setZoom] = useState(2);
  const [turns, setTurns] = useState(0);
  const blob = file.data;
  const image = blob !== undefined && blob.type.startsWith('image/');
  useEffect(() => {
    if (!blob || !image) return undefined;
    const next = URL.createObjectURL(blob);
    setUrl(next);
    return () => URL.revokeObjectURL(next);
  }, [blob, image]);
  const download = useMutation({
    mutationFn: () => apiDownload(`documents/${documentId}/download`, `${name ? 'invoice' : 'proof'}-${index + 1}`),
  });
  const label = `${name ?? t('proofFile')} ${index + 1}`;

  if (file.isPending) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  if (file.isError) return <p className="text-sm text-red-700">{t('proofUnavailable')}</p>;
  if (!image) {
    return (
      <div className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 text-sm">
        <span>{label}</span>
        <Button type="button" variant="outline" onClick={() => download.mutate()} disabled={download.isPending}>
          <Download className="size-4" aria-hidden />
          {t('downloadFile')}
        </Button>
      </div>
    );
  }
  return (
    <figure className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-1" role="toolbar" aria-label={label}>
        <Button
          type="button"
          variant="outline"
          aria-label={t('zoomOut')}
          disabled={zoom === 0}
          onClick={() => setZoom((value) => Math.max(0, value - 1))}
        >
          <ZoomOut className="size-4" aria-hidden />
        </Button>
        <span className="min-w-14 text-center text-sm tabular-nums" aria-live="polite" dir="ltr">
          {Math.round(ZOOMS[zoom] * 100)}%
        </span>
        <Button
          type="button"
          variant="outline"
          aria-label={t('zoomIn')}
          disabled={zoom === ZOOMS.length - 1}
          onClick={() => setZoom((value) => Math.min(ZOOMS.length - 1, value + 1))}
        >
          <ZoomIn className="size-4" aria-hidden />
        </Button>
        <Button type="button" variant="outline" aria-label={t('rotate')} onClick={() => setTurns((value) => (value + 1) % 4)}>
          <RotateCw className="size-4" aria-hidden />
        </Button>
        <Button type="button" variant="ghost" onClick={() => download.mutate()} disabled={download.isPending}>
          <Download className="size-4" aria-hidden />
          {t('downloadFile')}
        </Button>
      </div>
      <div className="flex max-h-[32rem] min-h-48 items-center justify-center overflow-auto rounded-lg border border-slate-200 bg-slate-100 p-2">
        {url ? (
          <img
            src={url}
            alt={label}
            className="max-w-none origin-center transition-transform"
            style={{ width: `min(${ZOOMS[zoom] * 100}%, ${ZOOMS[zoom] * 24}rem)`, transform: `rotate(${turns * 90}deg)` }}
          />
        ) : null}
      </div>
    </figure>
  );
}
