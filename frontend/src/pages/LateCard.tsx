import { useState } from 'react';
import { MessageCircle } from 'lucide-react';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Textarea } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import { reminderText, sumOf, whatsappLink } from '../reminder';
import type { Renter } from '../renters';
import { useOverdue } from './RentersPage';

/** What the renter is late with, and a reminder the owner sends from their own WhatsApp. Nothing late, nothing shown. */
export function LateCard({ renter, canRemind }: { renter: Renter; canRemind: boolean }) {
  const { t, locale } = useI18n();
  const me = useMe().data;
  const rows = (useOverdue(true)?.rows ?? []).filter((row) => row.renter.id === renter.id);
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  if (rows.length === 0) return null;
  const account = me?.memberships.find((membership) => membership.account.id === me.current?.account_id)?.account.name ?? '';
  const link = whatsappLink(renter.mobile, text);
  const change = (next: boolean) => {
    if (next) setText(reminderText(rows, { renter: renter.full_name, account }, t, locale));
    setOpen(next);
  };
  return (
    <Card className="flex flex-wrap items-center justify-between gap-3 border-red-200 bg-red-50" data-testid="renter-late">
      <div>
        <p className="font-bold text-red-900">{t('lateCardTitle').replace('{amount}', formatMoney(sumOf(rows), locale))}</p>
        <p className="text-sm text-red-800">
          {t('lateCardSince').replace('{count}', String(Math.max(...rows.map((row) => row.days_overdue))))}
        </p>
      </div>
      {!canRemind ? null : whatsappLink(renter.mobile, '') === null ? (
        <p className="text-sm text-red-800">{t('remindNoMobile')}</p>
      ) : (
        <FormDialog
          trigger={
            <Button variant="outline">
              <MessageCircle className="size-4" aria-hidden />
              {t('remindWhatsapp')}
            </Button>
          }
          title={t('remindTitle')}
          description={t('remindHint')}
          cancel={t('cancel')}
          open={open}
          onOpenChange={change}
          action={
            <Button asChild>
              <a href={link ?? undefined} target="_blank" rel="noopener noreferrer" onClick={() => setOpen(false)}>
                <MessageCircle className="size-4" aria-hidden />
                {t('remindOpen')}
              </a>
            </Button>
          }
        >
          <div>
            <Label htmlFor="remind-text">{t('remindMessage')}</Label>
            <Textarea id="remind-text" rows={10} value={text} onChange={(event) => setText(event.target.value)} />
          </div>
        </FormDialog>
      )}
    </Card>
  );
}
