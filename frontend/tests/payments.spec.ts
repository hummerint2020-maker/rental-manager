import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const PAYMENT = '01PAYMENTAAAAAAAAAAAAAAAAA';
const DEPOSIT = '01CHARGEDEP0S1TAAAAAAAAAAA';
const JANUARY = '01CHARGEJANAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const renter = {
  id: RENTER,
  party_type: 'individual',
  full_name: 'منى حسن',
  mobile: '+201001234567',
  email: null,
  employer: null,
  emergency_contact: null,
  id_number_last4: null,
  portal: 'none',
  archived_at: null,
  created_at: '2026-12-14T10:00:00+00:00',
  updated_at: '2026-12-14T10:00:00+00:00',
};
const charge = (id: string, type: string, due: string, amount: number) => ({
  id,
  type,
  status: 'open',
  state: 'upcoming',
  period_start: type === 'rent' ? due : null,
  period_end: null,
  due_date: due,
  amount: egp(amount),
  paid: egp(0),
  remaining: egp(amount),
  partially_paid: false,
  description: null,
});
const open = [charge(DEPOSIT, 'deposit', '2027-01-01', 1000000), charge(JANUARY, 'rent', '2027-01-01', 500000)];
const payment = (allocations: { id: string; type: string; amount: number }[], unallocated: number) => ({
  id: PAYMENT,
  status: 'posted',
  renter: { id: RENTER, name: 'منى حسن' },
  amount: egp(1200000),
  received_on: '2026-12-01',
  method: 'cash',
  reference: 'R-7',
  allocated: egp(1200000 - unallocated),
  unallocated: egp(unallocated),
  allocations: allocations.map((line) => ({
    charge: { id: line.id, type: line.type, period_start: null, period_end: null, due_date: '2027-01-01', description: null },
    amount: egp(line.amount),
    reversed: false,
  })),
  created_at: '2026-12-14T10:00:00Z',
});

test('staff record a payment that pays the oldest charges first', async ({ page }) => {
  let posts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    'GET charges': (request) => {
      expect(new URL(request.url()).searchParams.get('renter_id')).toBe(RENTER);
      return { status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } };
    },
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(25000) } } }),
    'POST payments': () => {
      posts += 1;
      // The first answer is lost; the retry must carry the same key.
      if (posts === 1) return { status: 503, body: error('internal_error', 'down') };
      return {
        status: 201,
        body: { data: payment([{ id: DEPOSIT, type: 'deposit', amount: 1000000 }, { id: JANUARY, type: 'rent', amount: 200000 }], 0) },
      };
    },
    [`GET payments/${PAYMENT}`]: () => ({
      status: 200,
      body: { data: payment([{ id: DEPOSIT, type: 'deposit', amount: 1000000 }, { id: JANUARY, type: 'rent', amount: 200000 }], 0) },
    }),
  });

  await page.goto(`/app/renters/${RENTER}`);
  await page.getByRole('link', { name: ar.recordPayment }).click();
  await expect(page.getByRole('heading', { name: ar.recordPayment })).toBeVisible();
  await expect(page.getByText(ar.renterCredit)).toBeVisible();
  await expect(page.getByRole('row')).toHaveCount(3);

  await page.getByLabel(ar.amount).fill('12000');
  await page.getByLabel(ar.receivedOn).fill('2026-12-01');
  await page.getByLabel(ar.paymentMethod).selectOption('cash');
  await page.getByLabel(ar.paymentReference).fill('R-7');
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await page.getByRole('button', { name: ar.savePayment }).click();

  await expect(page).toHaveURL(new RegExp(`/app/payments/${PAYMENT}$`));
  await expect(page.getByRole('heading', { name: new RegExp(ar.payment) })).toBeVisible();
  await expect(page.getByRole('cell', { name: ar.chargeDeposit })).toBeVisible();
  const sent = requests.filter((entry) => entry.key === 'POST payments');
  expect(sent).toHaveLength(2);
  expect(sent[0].headers['idempotency-key']).toBeTruthy();
  expect(sent[1].headers['idempotency-key']).toBe(sent[0].headers['idempotency-key']);
  expect(sent[1].body).toEqual({
    renter_id: RENTER,
    amount: egp(1200000),
    received_on: '2026-12-01',
    method: 'cash',
    reference: 'R-7',
  });
});

test('staff split a payment across the charges they choose', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager, 'en') } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(0) } } }),
    'POST payments': (request) => {
      const body = request.postDataJSON() as { received_on: string };
      if (body.received_on === '2999-01-01') {
        return { status: 400, body: error('validation_failed', 'bad', 'req-1', { fields: { received_on: 'too_large' } }) };
      }
      return { status: 201, body: { data: payment([{ id: JANUARY, type: 'rent', amount: 500000 }], 700000) } };
    },
    [`GET payments/${PAYMENT}`]: () => ({ status: 200, body: { data: payment([{ id: JANUARY, type: 'rent', amount: 500000 }], 700000) } }),
  });

  await page.goto(`/app/renters/${RENTER}/payment`);
  await page.getByLabel('Amount', { exact: true }).fill('12000');
  await page.getByLabel('Choose charges').check();
  await page.getByRole('row', { name: /Rent/ }).getByRole('button', { name: 'Pay in full' }).click();
  await expect(page.getByText('Left as credit')).toBeVisible();
  await page.getByRole('row', { name: /Deposit/ }).getByRole('textbox').fill('9000');
  await page.getByRole('button', { name: 'Save payment' }).click();
  await expect(page.getByRole('alert')).toHaveText('The charges you chose add up to more than the payment.');
  await page.getByRole('row', { name: /Deposit/ }).getByRole('textbox').fill('');

  await page.getByLabel('Date received').fill('2999-01-01');
  await page.getByRole('button', { name: 'Save payment' }).click();
  await expect(page.getByText("The date can't be after today.")).toBeVisible();
  await page.getByLabel('Date received').fill('2026-12-01');
  await page.getByRole('button', { name: 'Save payment' }).click();

  await expect(page.getByRole('heading', { name: /Payment/ })).toBeVisible();
  await expect(page.getByText('Kept as credit')).toBeVisible();
  const last = requests.filter((entry) => entry.key === 'POST payments').at(-1);
  expect(last?.body).toMatchObject({ allocations: [{ charge_id: JANUARY, amount: egp(500000) }] });
});

test('a renter cannot open the payment form', async ({ page }) => {
  const renterRole = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole) } }) });
  await page.goto(`/app/renters/${RENTER}/payment`);
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
});

const RECEIPT = '01RECE1PTAAAAAAAAAAAAAAAAA';
const summary = (over: Record<string, unknown> = {}) => ({
  id: RECEIPT,
  number: 'RCPT-2026-000001',
  status: 'issued',
  renter: { id: RENTER, name: 'منى حسن' },
  payment_id: PAYMENT,
  received_on: '2026-12-01',
  amount: egp(1200000),
  issued_at: '2026-12-14T10:00:00Z',
  voided_at: null,
  ...over,
});
const snapshot = {
  version: 1,
  number: 'RCPT-2026-000001',
  issued_on: '2026-12-14',
  issuer: { name: 'شركة الدلتا للعقارات', locale: 'ar' },
  renter: { id: RENTER, name: 'منى حسن' },
  contracts: [{ id: '01C0NTRACTAAAAAAAAAAAAAAAA', unit: 'شقة 12' }],
  payment: { id: PAYMENT, received_on: '2026-12-01', method: 'instapay', reference: 'TX-99' },
  currency: 'EGP',
  amount: 1200000,
  lines: [
    { charge_id: DEPOSIT, type: 'deposit', description: null, period_start: null, period_end: null, due_date: '2027-01-01', contract_id: null, unit: 'شقة 12', amount: 1000000 },
    { charge_id: JANUARY, type: 'rent', description: null, period_start: '2027-01-01', period_end: '2027-01-31', due_date: '2027-01-01', contract_id: null, unit: 'شقة 12', amount: 150000 },
  ],
  unallocated: 50000,
  approved_at: '2026-12-14T10:00:00Z',
  approved_by: 'أحمد',
  replaces: null,
};

test('staff filter the receipt register and open a receipt drawn from its snapshot', async ({ page }) => {
  const queries: Record<string, string>[] = [];
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET receipts': (request) => {
      const query = Object.fromEntries(new URL(request.url()).searchParams);
      queries.push(query);
      const rows = query.status === 'voided' ? [] : [summary()];
      return { status: 200, body: { data: rows, meta: { page: 1, per_page: 25, total: rows.length } } };
    },
    [`GET receipts/${RECEIPT}`]: () => ({
      status: 200,
      body: { data: { ...summary({ status: 'voided' }), void_reason: 'خطأ في المبلغ', snapshot } },
    }),
  });

  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).getByRole('link', { name: ar.receipts }).click();
  await expect(page.getByRole('heading', { name: ar.receipts })).toBeVisible();
  await page.getByLabel(ar.receiptStatus).selectOption('voided');
  await expect(page.getByText(ar.noReceipts)).toBeVisible();
  await page.getByLabel(ar.receiptStatus).selectOption('');
  await page.getByLabel(ar.fromDate).fill('2026-12-01');
  await expect.poll(() => queries.at(-1)?.from).toBe('2026-12-01');

  await page.getByRole('link', { name: /RCPT-2026-000001/ }).click();
  await expect(page.getByRole('heading', { name: /RCPT-2026-000001/ })).toBeVisible();
  await expect(page.getByRole('status')).toContainText('خطأ في المبلغ');
  await expect(page.getByText('شركة الدلتا للعقارات')).toBeVisible();
  await expect(page.getByRole('cell', { name: ar.chargeDeposit })).toBeVisible();
  await expect(page.getByRole('cell', { name: ar.keptAsCredit })).toBeVisible();
  await expect(page.getByText('This receipt is not a tax invoice.')).toBeVisible();
  await expect(page.getByText('هذا الإيصال ليس فاتورة ضريبية.', { exact: false })).toBeVisible();
  await expect(page.getByLabel(ar.verifyLink)).toHaveCount(0);

  await page.route(`**/wp-json/rental-manager/v1/receipts/${RECEIPT}/pdf`, (route) =>
    route.fulfill({
      status: 200,
      contentType: 'application/pdf',
      headers: { 'Content-Disposition': `attachment; filename="RCPT-2026-000001.pdf"; filename*=UTF-8''RCPT-2026-000001.pdf` },
      body: '%PDF-1.4 test',
    }),
  );
  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: ar.downloadPdf }).click();
  expect((await download).suggestedFilename()).toBe('RCPT-2026-000001.pdf');
});

test('with receipts.qr the receipt shows its check link with a copy button', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  const link = 'https://example.test/app/verify/AbCdEfGhIjKlMnOpQrStUv';
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET receipts/${RECEIPT}`]: () => ({ status: 200, body: { data: { ...summary(), snapshot, verify_url: link } } }),
  });

  await page.goto(`/app/receipts/${RECEIPT}`);
  const field = page.getByLabel(ar.verifyLink);
  await expect(field).toHaveValue(link);
  await expect(field).toHaveAttribute('readonly', '');
  await expect(field).toHaveAttribute('dir', 'ltr');
  await expect(page.getByText(ar.verifyLinkHint)).toBeVisible();
  await page.getByRole('button', { name: ar.copy, exact: true }).click();
  await expect(page.getByRole('button', { name: ar.copied })).toBeVisible();
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(link);
});

test('the owner reverses a payment with a reason and their password, then records it again', async ({ page }) => {
  const owner = membership('owner');
  const NEXT = '01RECE1PTNEXTAAAAAAAAAAAAA';
  const posted = { ...payment([{ id: JANUARY, type: 'rent', amount: 500000 }], 700000), receipt: { id: RECEIPT, number: 'RCPT-2026-000001', status: 'issued' } };
  let attempts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    [`GET payments/${PAYMENT}`]: () => ({ status: 200, body: { data: posted } }),
    [`POST payments/${PAYMENT}/reverse`]: () => {
      attempts += 1;
      if (attempts === 1) return { status: 422, body: error('password_incorrect', 'كلمة المرور غير صحيحة.') };
      return {
        status: 200,
        body: {
          data: {
            ...posted,
            status: 'reversed',
            allocations: posted.allocations.map((line) => ({ ...line, reversed: true })),
            receipt: { ...posted.receipt, status: 'voided' },
          },
        },
      };
    },
    [`GET receipts/${RECEIPT}`]: () => ({
      status: 200,
      body: { data: { ...summary({ status: 'voided' }), void_reason: 'مبلغ خطأ', snapshot, replaced_by: null } },
    }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(0) } } }),
    'POST payments': () => ({ status: 201, body: { data: { ...posted, receipt: { id: NEXT, number: 'RCPT-2026-000002', status: 'issued' } } } }),
  });

  await page.goto(`/app/payments/${PAYMENT}`);
  await page.getByRole('button', { name: ar.reversePayment }).click();
  const dialog = page.getByRole('dialog', { name: ar.reversePayment });
  await dialog.getByLabel(ar.voidReason).fill('مبلغ خطأ');
  await dialog.getByLabel(ar.confirmPassword).fill('wrong');
  await dialog.getByRole('button', { name: ar.reversePayment }).click();
  await expect(dialog.getByText('كلمة المرور غير صحيحة.')).toBeVisible();
  await expect(dialog.getByLabel(ar.confirmPassword)).toHaveValue('');

  await dialog.getByLabel(ar.confirmPassword).fill('right');
  await dialog.getByRole('button', { name: ar.reversePayment }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(ar.paymentReversed, { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.reversePayment })).toHaveCount(0);
  const reversals = requests.filter((request) => request.key === `POST payments/${PAYMENT}/reverse`);
  expect(reversals.map((request) => request.body)).toEqual([
    { reason: 'مبلغ خطأ', password: 'wrong' },
    { reason: 'مبلغ خطأ', password: 'right' },
  ]);
  // A refused attempt is not stored, so the corrected one goes with a new idempotency key.
  expect(reversals[0].headers['idempotency-key']).not.toBe(reversals[1].headers['idempotency-key']);

  await page.goto(`/app/receipts/${RECEIPT}`);
  await page.getByRole('link', { name: ar.recordAgain }).click();
  await expect(page.getByText(ar.recordAgainNote)).toBeVisible();
  await page.getByLabel(ar.amount).fill('12000');
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect.poll(() => requests.find((request) => request.key === 'POST payments')?.body).toMatchObject({
    renter_id: RENTER,
    replaces_receipt_id: RECEIPT,
  });
});

test('staff put credit towards a charge and pay the rest back', async ({ page }) => {
  let credit = 200000;
  let refunds = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(credit) } } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    [`POST renters/${RENTER}/credit/allocations`]: () => {
      credit = 0;
      return { status: 200, body: { data: { credit: egp(0), charge: open[1] } } };
    },
    [`POST renters/${RENTER}/credit/refunds`]: () => {
      refunds += 1;
      if (refunds === 1) return { status: 422, body: error('insufficient_credit', 'لا يملك المستأجر هذا الرصيد.') };
      credit = 0;
      return { status: 201, body: { data: { credit: egp(0), refund: { id: '01REFUNDAAAAAAAAAAAAAAAAAA' } } } };
    },
  });

  await page.goto(`/app/renters/${RENTER}`);
  const shown = new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', minimumFractionDigits: 0, maximumFractionDigits: 2 });
  await expect(page.getByText(shown.format(2000), { exact: true })).toBeVisible();
  await page.getByRole('button', { name: ar.refundCredit }).click();
  const refund = page.getByRole('dialog', { name: ar.refundCredit });
  await expect(refund.getByLabel(ar.amount)).toHaveValue('2000');
  await refund.getByLabel(ar.paymentReference).fill('R-9');
  await refund.getByRole('button', { name: ar.refundCredit }).click();
  await expect(refund.getByRole('alert')).toContainText('لا يملك المستأجر هذا الرصيد.');
  await refund.getByRole('button', { name: ar.cancel }).click();

  await page.getByRole('button', { name: ar.useCredit }).click();
  const use = page.getByRole('dialog', { name: ar.useCredit });
  await use.getByLabel(ar.creditCharge).selectOption(JANUARY);
  await expect(use.getByLabel(ar.amount)).toHaveValue('2000');
  await use.getByRole('button', { name: ar.useCredit }).click();
  await expect(use).toBeHidden();
  await expect(page.getByText(ar.noCredit)).toBeVisible();

  const used = requests.filter((request) => request.key === `POST renters/${RENTER}/credit/allocations`);
  expect(used.map((request) => request.body)).toEqual([{ charge_id: JANUARY, amount: egp(200000) }]);
  const tried = requests.find((request) => request.key === `POST renters/${RENTER}/credit/refunds`);
  expect(tried?.body).toMatchObject({ amount: egp(200000), method: 'cash', reference: 'R-9' });
  expect(tried?.headers['idempotency-key']).toBeTruthy();
});

test('staff read a renter statement for a range and download it', async ({ page }) => {
  const line = (date: string, kind: string, debit: number, credit: number, balance: number, extra: object = {}) => ({
    date,
    kind,
    debit: debit ? egp(debit) : null,
    credit: credit ? egp(credit) : null,
    balance: egp(balance),
    charge: null,
    transaction: null,
    charges: [],
    reason: null,
    ...extra,
  });
  const rent = { id: JANUARY, type: 'rent', description: null, period_start: '2027-01-01', period_end: '2027-01-31', due_date: '2027-01-01' };
  const statement = {
    renter: { id: RENTER, name: 'منى حسن' },
    currency: 'EGP',
    from: '2027-01-01',
    to: '2027-03-31',
    opening_balance: egp(-1200000),
    total_debit: egp(1500000),
    total_credit: egp(300000),
    closing_balance: egp(0),
    lines: [
      line('2027-01-01', 'charge', 1500000, 0, 300000, { charge: rent }),
      line('2027-01-05', 'waiver', 0, 300000, 0, { charge: rent, reason: 'خصم بالاتفاق' }),
    ],
    pending: [],
  };
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(0) } } }),
    [`GET renters/${RENTER}/statement`]: (request) => {
      const query = new URL(request.url()).searchParams;
      if ((query.get('from') ?? '') > (query.get('to') ?? '9999')) {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { to: 'too_small' } }) };
      }
      return { status: 200, body: { data: statement } };
    },
    [`GET renters/${RENTER}/statement/csv`]: () => ({ status: 200, body: 'csv' }),
  });

  await page.goto(`/app/renters/${RENTER}`);
  await expect(page.getByRole('heading', { name: ar.statement })).toBeVisible();
  await page.getByLabel(ar.statementFrom).fill('2027-01-01');
  await page.getByLabel(ar.statementTo).fill('2027-03-31');
  await expect(page.getByRole('cell', { name: `${ar.waiveCharge}: ${ar.chargeRent}`, exact: false })).toBeVisible();
  await expect(page.getByText('خصم بالاتفاق', { exact: false })).toBeVisible();
  await expect(page.getByRole('cell', { name: ar.statementOpening })).toBeVisible();

  const csv = page.waitForRequest((request) => request.url().includes(`renters/${RENTER}/statement/csv`));
  await page.getByRole('button', { name: ar.downloadCsv }).click();
  const url = new URL((await csv).url());
  expect([url.searchParams.get('from'), url.searchParams.get('to')]).toEqual(['2027-01-01', '2027-03-31']);

  await page.getByLabel(ar.statementFrom).fill('2027-04-01');
  await expect(page.getByText(ar.fieldOutOfRange)).toBeVisible();
  const asked = requests.filter((request) => request.key === `GET renters/${RENTER}/statement`);
  expect(asked.length).toBeGreaterThan(1);
});
