import { useEffect, useRef, useState, type ChangeEvent } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Camera, ImagePlus, Trash2 } from 'lucide-react';
import { apiBlob, apiUpload } from '../api';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { fieldErrors } from '../lib/fields';
import { MAX_PHOTOS } from '../maintenance';
import { Button } from './ui/button';

export type PickedPhoto = { id: string; name: string };

/** Take or choose up to five photos; each is uploaded at once and kept by id until the form is sent. */
export function PhotoPicker({
  photos,
  onChange,
  idPrefix,
}: {
  photos: PickedPhoto[];
  onChange: (photos: PickedPhoto[]) => void;
  idPrefix: string;
}) {
  const { t } = useI18n();
  const [uploading, setUploading] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const camera = useRef<HTMLInputElement>(null);
  const files = useRef<HTMLInputElement>(null);

  const upload = async (event: ChangeEvent<HTMLInputElement>) => {
    const chosen = Array.from(event.target.files ?? []);
    event.target.value = '';
    if (chosen.length === 0) return;
    setProblem(null);
    if (photos.length + chosen.length > MAX_PHOTOS) {
      setProblem(t('tooManyPhotos'));
      return;
    }
    setUploading(true);
    let current = photos;
    try {
      for (const file of chosen) {
        const document = await apiUpload<{ id: string }>('documents/maintenance-photos', file);
        current = [...current, { id: document.id, name: file.name }];
        onChange(current);
      }
    } catch (error) {
      const fields = fieldErrors(error, t);
      setProblem(fields?.file ?? messageOf(error, t('uploadFailed')));
    } finally {
      setUploading(false);
    }
  };

  return (
    <div className="flex flex-col gap-2">
      <p className="text-sm text-slate-600">{t('maintenancePhotosHint')}</p>
      {photos.length > 0 ? (
        <ul className="flex flex-col gap-1 text-sm">
          {photos.map((photo) => (
            <li key={photo.id} className="flex items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2">
              <span className="truncate" dir="auto">
                {photo.name}
              </span>
              <Button
                type="button"
                variant="ghost"
                aria-label={`${t('removeFile')} ${photo.name}`}
                onClick={() => onChange(photos.filter((item) => item.id !== photo.id))}
              >
                <Trash2 className="size-4" aria-hidden />
              </Button>
            </li>
          ))}
        </ul>
      ) : null}
      <div className="grid grid-cols-2 gap-2">
        <Button type="button" variant="outline" disabled={uploading} onClick={() => camera.current?.click()}>
          <Camera className="size-4" aria-hidden />
          {t('takePhoto')}
        </Button>
        <Button type="button" variant="outline" disabled={uploading} onClick={() => files.current?.click()}>
          <ImagePlus className="size-4" aria-hidden />
          {t('choosePhotos')}
        </Button>
      </div>
      <input
        ref={camera}
        id={`${idPrefix}-camera`}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        capture="environment"
        className="sr-only"
        tabIndex={-1}
        aria-label={t('takePhoto')}
        onChange={(event) => void upload(event)}
      />
      <input
        ref={files}
        id={`${idPrefix}-files`}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        multiple
        className="sr-only"
        tabIndex={-1}
        aria-label={t('choosePhotos')}
        onChange={(event) => void upload(event)}
      />
      {uploading ? <p className="text-sm text-slate-600">{t('uploading')}</p> : null}
      {problem ? (
        <p role="alert" className="text-sm text-red-700">
          {problem}
        </p>
      ) : null}
    </div>
  );
}

/** A request's photos as small pictures; each opens full size in a new tab. */
export function PhotoGrid({ ids }: { ids: string[] }) {
  if (ids.length === 0) return null;
  return (
    <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5">
      {ids.map((id, index) => (
        <li key={id}>
          <Thumb id={id} index={index} />
        </li>
      ))}
    </ul>
  );
}

function Thumb({ id, index }: { id: string; index: number }) {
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
  const label = `${t('photo')} ${index + 1}`;
  if (file.isError) return <span className="text-xs text-red-700">{t('proofUnavailable')}</span>;
  if (!url) return <span className="block aspect-square rounded-md bg-slate-100" aria-label={label} />;
  return (
    <a href={url} target="_blank" rel="noreferrer" className="block">
      <img src={url} alt={label} className="aspect-square w-full rounded-md object-cover" />
    </a>
  );
}
