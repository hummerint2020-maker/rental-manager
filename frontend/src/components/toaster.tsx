import { useEffect, useState } from 'react';
import { Toast } from 'radix-ui';
import { X } from 'lucide-react';
import { useI18n } from '../i18n';
import { onProblem, type Problem } from '../lib/errors';

type Item = Problem & { key: number };

/** Global error toast; shows the request id so support can find the failing request in the logs. */
export function Toaster() {
  const { t } = useI18n();
  const [items, setItems] = useState<Item[]>([]);
  useEffect(() => onProblem((problem) => setItems((list) => [...list, { ...problem, key: Date.now() + list.length }])), []);
  const close = (key: number) => setItems((list) => list.filter((item) => item.key !== key));

  return (
    <Toast.Provider duration={8000}>
      {items.map((item) => (
        <Toast.Root
          key={item.key}
          type="foreground"
          onOpenChange={(open) => (open ? undefined : close(item.key))}
          className="flex items-start gap-3 rounded-xl border border-red-200 bg-white p-4 text-start shadow-lg"
        >
          <div className="grow">
            <Toast.Title className="text-sm font-bold text-red-800">{item.message}</Toast.Title>
            {item.requestId ? (
              <Toast.Description className="mt-1 text-xs text-slate-600">
                {t('requestId')}: <span dir="ltr" className="font-mono">{item.requestId}</span>
              </Toast.Description>
            ) : null}
          </div>
          <Toast.Close aria-label={t('dismiss')} className="rounded p-1 text-slate-500 hover:bg-slate-100">
            <X className="size-4" aria-hidden />
          </Toast.Close>
        </Toast.Root>
      ))}
      <Toast.Viewport className="fixed end-4 bottom-20 z-50 md:bottom-4 flex w-96 max-w-[calc(100vw-2rem)] flex-col gap-2 outline-none" />
    </Toast.Provider>
  );
}
