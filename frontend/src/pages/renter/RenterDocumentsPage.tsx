import { useMutation, useQuery } from '@tanstack/react-query';
import { FileDown } from 'lucide-react';
import { apiDownload, apiPage } from '../../api';
import { Button } from '../../components/ui/button';
import { Card } from '../../components/ui/card';
import { useI18n, type MessageKey } from '../../i18n';
import type { DocumentItem } from '../../portal';

const typeLabels: Record<string, MessageKey> = {
  contract: 'docContract',
  renter_id: 'docRenterId',
  payment_proof: 'docPaymentProof',
  receipt_pdf: 'docReceipt',
};

/** The documents shared with the renter (PLAN T6.4), newest first. */
export function RenterDocumentsPage() {
  const { t, locale } = useI18n();
  const documents = useQuery({
    queryKey: ['documents', 'own'],
    queryFn: () => apiPage<DocumentItem>('documents?per_page=100'),
  });
  const download = useMutation({
    mutationFn: (document: DocumentItem) => apiDownload(`documents/${document.id}/download`, document.name),
  });

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('documents')}</h1>
      <Card className="p-0">
        {documents.data && documents.data.data.length === 0 ? (
          <p className="p-4 text-sm text-slate-600">{t('noDocuments')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(documents.data?.data ?? []).map((document) => (
              <li key={document.id} className="flex items-center justify-between gap-2 px-4 py-3 text-sm">
                <span className="flex min-w-0 flex-col">
                  <span className="truncate font-medium" dir="auto">
                    {document.name}
                  </span>
                  <span className="text-xs text-slate-500">
                    {t(typeLabels[document.type] ?? 'docOther')} ·{' '}
                    {new Date(document.attached_at ?? document.created_at).toLocaleDateString(locale === 'ar' ? 'ar-EG' : 'en-GB')}
                  </span>
                </span>
                <Button
                  type="button"
                  variant="outline"
                  aria-label={`${t('downloadFile')} ${document.name}`}
                  disabled={download.isPending}
                  onClick={() => download.mutate(document)}
                >
                  <FileDown className="size-4" aria-hidden />
                </Button>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </section>
  );
}
