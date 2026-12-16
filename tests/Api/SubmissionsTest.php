<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * Renter payment submissions (PLAN T6.1): a claim with proof that is not money, for the renter's own charges
 * only, changed only after staff ask for a clarification, withdrawn until staff decide, and an event for each step.
 */
final class SubmissionsTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        add_filter('rm_is_uploaded_file', '__return_true');
        $this->world = new World($this->db);
        $this->renter = $this->renterRow('منى');
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => $this->renterId($this->renter)],
            ['id' => $this->world->a->memberships['renter']]
        );
    }

    protected function tearDown(): void
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        foreach (
            (array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $this->db->prefix
                . 'rm_documents')) as $key
        ) {
            $storage->delete((string) $key);
        }
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testARenterReportsAPaymentWithProofAndItIsNotMoneyYet(): void
    {
        $renter = $this->world->a->user('renter');
        $this->contract($this->renter, 'شقة 1');
        $rent = $this->chargeOf($this->renter, 'rent');
        [$status, $body] = $this->upload($renter, SampleFiles::pdf(), 'تحويل.pdf');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $proof = $body['data']['id'];
        self::assertSame(['payment_proof', 'pending'], [$body['data']['type'], $body['data']['status']]);

        [$status, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(500000), 'paid_on' => '2026-12-10', 'method' => 'instapay',
            'reference' => 'IP-778', 'note' => 'إيجار يناير', 'charge_ids' => [$rent], 'document_ids' => [$proof],
        ], [], 'submit-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $submission = $body['data'];
        self::assertSame(
            ['pending', 500000, '2026-12-10', 'instapay', 'IP-778', false],
            [
                $submission['status'], $submission['amount']['amount'], $submission['paid_on'],
                $submission['method'], $submission['reference'], $submission['duplicate'],
            ]
        );
        self::assertSame([$rent], array_column($submission['charges'], 'id'));
        self::assertSame([['id' => $proof, 'type' => 'payment_proof']], $submission['documents']);
        self::assertSame(['submitted'], array_column($submission['events'], 'action'));
        self::assertSame(['role' => 'renter', 'name' => 'منى'], $submission['events'][0]['actor']);
        self::assertSame([$rent], $submission['events'][0]['changes']['charge_ids']);
        self::assertSame(0, $this->rows('rm_transactions'), 'A submission is a claim, not money.');
        self::assertSame(1, $this->rows('rm_submission_items'));

        [$status] = $this->call($renter, 'GET', '/documents/' . $proof);
        self::assertSame(200, $status, 'The renter sees the proof they attached.');
        [$status, $body] = $this->call($renter, 'GET', '/renters/' . $this->renter . '/statement', null, [
            'to' => '2027-01-31',
        ]);
        self::assertSame(200, $status);
        self::assertSame([[
            'id' => $submission['id'], 'status' => 'pending', 'paid_on' => '2026-12-10',
            'amount' => $this->egp(500000), 'method' => 'instapay', 'reference' => 'IP-778',
        ]], $body['data']['pending']);
        self::assertSame(1500000, $body['data']['closing_balance']['amount'], 'The claim leaves the balance alone.');

        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/submissions', null, [
            'status' => 'pending',
        ]);
        self::assertSame(200, $status);
        self::assertSame([$submission['id']], array_column($body['data'], 'id'));
        [$status, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(500000), 'paid_on' => '2026-12-10', 'method' => 'instapay',
            'reference' => 'IP-778', 'document_ids' => [$this->proof($renter)],
        ], [], 'submit-2');
        self::assertSame(201, $status);
        self::assertTrue($body['data']['duplicate'], 'The same reference, amount and method is claimed twice.');
        self::assertSame(2, $this->rows('rm_payment_submissions'), 'A duplicate is a warning, never a block.');
    }

    public function testProofIsRequiredUnlessCashAndTheClaimIsChecked(): void
    {
        $renter = $this->world->a->user('renter');
        $this->contract($this->renter, 'شقة 2');
        $claim = ['amount' => $this->egp(10000), 'paid_on' => '2026-12-01', 'method' => 'bank_transfer'];

        [$status, $body] = $this->call($renter, 'POST', '/submissions', $claim, [], 'proof-1');
        self::assertSame(400, $status, (string) wp_json_encode($body));
        self::assertSame(['document_ids' => 'required'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(10000, 'USD'), 'paid_on' => '2099-01-01', 'method' => 'cash',
            'charge_ids' => 'x', 'smuggled' => 1,
        ], [], 'proof-2');
        self::assertSame(400, $status);
        self::assertSame(
            ['charge_ids', 'smuggled'],
            array_keys($body['error']['details']['fields'])
        );
        [$status, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(10000, 'USD'), 'paid_on' => '2099-01-01', 'method' => 'cash',
        ], [], 'proof-3');
        self::assertSame(
            ['amount' => 'currency_mismatch', 'paid_on' => 'too_large'],
            $body['error']['details']['fields']
        );

        [$status, $body] = $this->call($renter, 'POST', '/submissions', ['method' => 'cash'] + $claim, [], 'cash');
        self::assertSame(201, $status, 'Cash needs no proof.');
        self::assertSame([], $body['data']['documents']);

        $staffProof = $this->upload($this->world->a->user('manager'), SampleFiles::pdf(), 'p.pdf', 'payment_proof');
        self::assertSame(201, $staffProof[0]);
        [$status, $body] = $this->call($renter, 'POST', '/submissions', $claim + [
            'document_ids' => [$staffProof[1]['data']['id']],
        ], [], 'proof-4');
        self::assertSame([404, 'document_not_found'], [$status, $body['error']['code']], 'Only your own uploads.');
        self::assertSame(1, $this->rows('rm_payment_submissions'), 'The failed attempt left nothing behind.');
    }

    public function testARenterCannotSubmitForAnotherRentersChargeAndStaffCannotSubmit(): void
    {
        $renter = $this->world->a->user('renter');
        $other = $this->renterRow('سعيد');
        $this->contract($this->renter, 'شقة 3');
        $this->contract($other, 'شقة 4');
        $foreign = $this->chargeOf($other, 'rent');
        $claim = ['amount' => $this->egp(10000), 'paid_on' => '2026-12-01', 'method' => 'cash'];

        foreach ([$foreign, '01ZZZZZZZZZZZZZZZZZZZZZZZZ'] as $index => $charge) {
            [$status, $body] = $this->call($renter, 'POST', '/submissions', $claim + [
                'charge_ids' => [$charge],
            ], [], 'foreign-' . $index);
            self::assertSame([404, 'not_found'], [$status, $body['error']['code']]);
        }
        self::assertSame(0, $this->rows('rm_payment_submissions'));

        foreach (['owner', 'manager'] as $role) {
            $user = $this->world->a->user($role);
            [$status] = $this->call($user, 'POST', '/submissions', $claim, [], 'staff-' . $role);
            self::assertSame(403, $status, $role);
            [$status] = $this->upload($user, SampleFiles::pdf(), 'p.pdf');
            self::assertSame(403, $status, $role . ' uploads proof through POST /documents.');
        }
        [$status] = $this->call(null, 'GET', '/submissions');
        self::assertSame(401, $status);
    }

    public function testARenterCorrectsAfterAClarificationAndCanWithdraw(): void
    {
        $renter = $this->world->a->user('renter');
        $this->contract($this->renter, 'شقة 5');
        $rent = $this->chargeOf($this->renter, 'rent');
        $deposit = $this->chargeOf($this->renter, 'deposit');
        [, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(400000), 'paid_on' => '2026-12-05', 'method' => 'cash', 'charge_ids' => [$rent],
        ], [], 'edit-1');
        $id = $body['data']['id'];
        $fix = [
            'amount' => $this->egp(500000), 'paid_on' => '2026-12-05', 'method' => 'wallet',
            'reference' => 'W-1', 'charge_ids' => [$deposit, $rent],
        ];

        [$status, $body] = $this->call($renter, 'PUT', '/submissions/' . $id, $fix, [], 'edit-2');
        self::assertSame([409, 'submission_not_editable'], [$status, $body['error']['code']]);
        $this->setStatus($id, 'clarification_requested');
        [$status, $body] = $this->call($renter, 'PUT', '/submissions/' . $id, $fix, [], 'edit-3');
        self::assertSame(400, $status, 'Switching from cash needs proof.');
        self::assertSame(['document_ids' => 'required'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($renter, 'PUT', '/submissions/' . $id, $fix + [
            'document_ids' => [$this->proof($renter)],
        ], [], 'edit-4');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame(['pending', 500000, 'wallet'], [$data['status'], $data['amount']['amount'], $data['method']]);
        self::assertSame([$deposit, $rent], array_column($data['charges'], 'id'), 'Ordered by charge.');
        self::assertCount(1, $data['documents']);
        self::assertSame(['submitted', 'resubmitted'], array_column($data['events'], 'action'));
        $changes = $data['events'][1]['changes'];
        self::assertSame(
            ['added_document_ids', 'charge_ids', 'claimed_amount', 'method', 'reference', 'status'],
            self::sorted($changes)
        );
        self::assertSame(['pending', 500000], [$changes['status'], $changes['claimed_amount']]);

        $this->setStatus($id, 'clarification_requested');
        [$status, $body] = $this->call($renter, 'POST', '/submissions/' . $id . '/withdraw', [
            'note' => 'دفعت كاش للحارس',
        ], [], 'withdraw-1');
        self::assertSame(200, $status);
        self::assertSame('withdrawn', $body['data']['status']);
        self::assertSame(['submitted', 'resubmitted', 'withdrawn'], array_column($body['data']['events'], 'action'));
        self::assertSame('دفعت كاش للحارس', $body['data']['events'][2]['note']);
        [$status, $body] = $this->call($renter, 'POST', '/submissions/' . $id . '/withdraw', [], [], 'withdraw-2');
        self::assertSame([409, 'submission_not_withdrawable'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($renter, 'PUT', '/submissions/' . $id, $fix, [], 'edit-5');
        self::assertSame([409, 'submission_not_editable'], [$status, $body['error']['code']]);
        self::assertSame(3, $this->rows('rm_submission_events'));
        self::assertSame(3, (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM %i WHERE account_id = %d AND action LIKE 'submission.%'",
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id
        )));

        foreach (['owner', 'manager'] as $role) {
            $user = $this->world->a->user($role);
            [$status] = $this->call($user, 'PUT', '/submissions/' . $id, $fix, [], 'staff-edit-' . $role);
            self::assertSame(403, $status);
            [$status] = $this->call($user, 'POST', '/submissions/' . $id . '/withdraw', [], [], 'staff-w-' . $role);
            self::assertSame(403, $status);
        }
    }

    public function testARenterSeesOnlyTheirOwnSubmissions(): void
    {
        $renter = $this->world->a->user('renter');
        $other = $this->renterRow('سعيد');
        [, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(1000), 'paid_on' => '2026-12-01', 'method' => 'cash',
        ], [], 'own-1');
        $own = $body['data']['id'];
        $foreign = $this->submissionRow($other);

        [$status, $body] = $this->call($renter, 'GET', '/submissions');
        self::assertSame(200, $status);
        self::assertSame([$own], array_column($body['data'], 'id'));
        [, $body] = $this->call($renter, 'GET', '/submissions', null, ['renter_id' => $other]);
        self::assertSame([], $body['data']);
        $claim = ['amount' => $this->egp(1), 'paid_on' => '2026-12-01', 'method' => 'cash'];
        foreach ([['GET', '', null], ['PUT', '', $claim], ['POST', '/withdraw', []]] as [$method, $tail, $payload]) {
            $path = '/submissions/' . $foreign . $tail;
            [$status, $body] = $this->call($renter, $method, $path, $payload, [], 'x' . $method);
            self::assertSame([404, 'not_found'], [$status, $body['error']['code']], $method . $tail);
        }

        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'GET', '/submissions');
        self::assertSame(2, $body['meta']['total'] ?? count($body['data']));
        [, $body] = $this->call($owner, 'GET', '/submissions', null, ['renter_id' => $other]);
        self::assertSame([$foreign], array_column($body['data'], 'id'));
        [$status, $body] = $this->call($owner, 'GET', '/submissions/' . $foreign);
        self::assertSame(200, $status);
        self::assertSame('clarification_requested', $body['data']['status']);
    }

    public function testAnApprovedPaymentWithTheSameReferenceIsFlagged(): void
    {
        $renter = $this->world->a->user('renter');
        [$status] = $this->call($this->world->a->user('owner'), 'POST', '/payments', [
            'renter_id' => $this->renter, 'amount' => $this->egp(250000), 'received_on' => '2026-12-02',
            'method' => 'bank_transfer', 'reference' => 'BT-9',
        ], [], 'pay-1');
        self::assertSame(201, $status);
        [, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(250000), 'paid_on' => '2026-12-02', 'method' => 'bank_transfer',
            'reference' => 'BT-9', 'document_ids' => [$this->proof($renter)],
        ], [], 'dup-1');
        self::assertTrue($body['data']['duplicate']);
        [, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(250001), 'paid_on' => '2026-12-02', 'method' => 'bank_transfer',
            'reference' => 'BT-9', 'document_ids' => [$this->proof($renter)],
        ], [], 'dup-2');
        self::assertFalse($body['data']['duplicate'], 'Another amount is another payment.');
    }

    public function testStaffApproveASubmissionIntoAPaymentWithAReceipt(): void
    {
        $renter = $this->world->a->user('renter');
        $manager = $this->world->a->user('manager');
        $this->contract($this->renter, 'شقة 6');
        $rent = $this->chargeOf($this->renter, 'rent');
        [, $body] = $this->call($renter, 'POST', '/submissions', [
            'amount' => $this->egp(600000), 'paid_on' => '2026-12-10', 'method' => 'cash', 'reference' => 'C-1',
            'charge_ids' => [$rent],
        ], [], 'approve-1');
        $id = $body['data']['id'];

        [$status] = $this->call($renter, 'POST', '/submissions/' . $id . '/approve', [], [], 'approve-renter');
        self::assertSame(403, $status, 'Renters do not approve.');
        [$status, $body] = $this->call($manager, 'POST', '/submissions/' . $id . '/approve', [
            'amount' => $this->egp(550000), 'received_on' => '2026-12-12',
            'allocations' => [['charge_id' => $rent, 'amount' => $this->egp(500000)]],
        ], [], 'approve-2');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $data = $body['data'];
        self::assertSame('approved', $data['status']);
        self::assertNotNull($data['decided_at']);
        self::assertSame(
            [550000, '2026-12-12'],
            [$data['payment']['amount']['amount'], $data['payment']['received_on']]
        );
        self::assertNotNull($data['payment']['receipt']['number']);
        $event = $data['events'][1];
        self::assertSame(['approved', 'manager'], [$event['action'], $event['actor']['role']]);
        self::assertSame([['charge_id' => $rent, 'amount' => 500000]], $event['changes']['allocations']);
        self::assertSame(50000, $event['changes']['credit'], 'What the split leaves stays as credit.');

        $submissionId = (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_payment_submissions',
            $id
        ));
        self::assertSame(1, $this->rowsWhere('rm_transactions', 'source_submission_id = ' . $submissionId));
        self::assertSame(1, $this->rows('rm_receipts'));
        [, $body] = $this->call($manager, 'GET', '/payments/' . $data['payment']['id']);
        self::assertSame(['cash', 'C-1'], [$body['data']['method'], $body['data']['reference']]);
        $filter = ['renter_id' => $this->renter, 'status' => 'settled'];
        [, $body] = $this->call($manager, 'GET', '/charges', null, $filter);
        self::assertSame([$rent], array_column($body['data'], 'id'));

        $again = ['approve' => [], 'reject' => ['reason_code' => 'duplicate'], 'clarify' => ['note' => 'ما هذا؟']];
        foreach ($again as $act => $payload) {
            $path = '/submissions/' . $id . '/' . $act;
            [$status, $body] = $this->call($manager, 'POST', $path, $payload, [], 'again-' . $act);
            self::assertSame([409, 'submission_not_pending'], [$status, $body['error']['code']], $act);
        }
        [$status, $body] = $this->call($renter, 'GET', '/submissions/' . $id);
        self::assertSame(200, $status);
        self::assertSame($data['payment']['receipt']['id'], $body['data']['payment']['receipt']['id']);
        self::assertSame(1, $this->rows('rm_transactions'));
    }

    public function testRejectingOrAskingForAClarificationPostsNoMoney(): void
    {
        $renter = $this->world->a->user('renter');
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter, 'شقة 7');
        $claim = ['amount' => $this->egp(300000), 'paid_on' => '2026-12-09', 'method' => 'cash'];
        [, $body] = $this->call($renter, 'POST', '/submissions', $claim, [], 'decide-1');
        $first = $body['data']['id'];
        [, $body] = $this->call($renter, 'POST', '/submissions', $claim, [], 'decide-2');
        $second = $body['data']['id'];

        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $first . '/reject', [
            'reason_code' => 'other',
        ], [], 'reject-1');
        self::assertSame(['note' => 'required'], $body['error']['details']['fields'] ?? null, (string) $status);
        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $first . '/reject', [
            'reason_code' => 'lost',
        ], [], 'reject-2');
        self::assertSame(['reason_code'], array_keys($body['error']['details']['fields']));
        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $first . '/reject', [
            'reason_code' => 'not_received', 'note' => 'لم يصل المبلغ',
        ], [], 'reject-3');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame('rejected', $body['data']['status']);
        self::assertSame(
            ['rejected', 'not_received', 'لم يصل المبلغ'],
            [$body['data']['events'][1]['action'], $body['data']['events'][1]['reason_code'],
                $body['data']['events'][1]['note']]
        );
        [$status, $body] = $this->call($renter, 'POST', '/submissions/' . $first . '/withdraw', [], [], 'late-w');
        self::assertSame([409, 'submission_not_withdrawable'], [$status, $body['error']['code']]);

        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $second . '/clarify', [], [], 'clarify-1');
        self::assertSame(['note' => 'required'], $body['error']['details']['fields']);
        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $second . '/clarify', [
            'note' => 'ارفع صورة الإيصال',
        ], [], 'clarify-2');
        self::assertSame(200, $status);
        self::assertSame('clarification_requested', $body['data']['status']);
        foreach (['rm_transactions', 'rm_allocations', 'rm_receipts'] as $table) {
            self::assertSame(0, $this->rows($table), $table);
        }
        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $second . '/approve', [], [], 'early');
        self::assertSame([409, 'submission_not_pending'], [$status, $body['error']['code']], 'It waits on the renter.');

        [$status] = $this->call($renter, 'PUT', '/submissions/' . $second, $claim + [
            'document_ids' => [$this->proof($renter)],
        ], [], 'decide-fix');
        self::assertSame(200, $status);
        [$status, $body] = $this->call($owner, 'POST', '/submissions/' . $second . '/approve', [], [], 'decide-ok');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([300000, '2026-12-09'], [
            $body['data']['payment']['amount']['amount'], $body['data']['payment']['received_on'],
        ], 'Without changes staff confirm what the renter claimed.');
        self::assertSame(
            ['submitted', 'clarification_requested', 'resubmitted', 'approved'],
            array_column($body['data']['events'], 'action')
        );
    }

    private function rowsWhere(string $table, string $where): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND ' . $where,
            $this->db->prefix . $table,
            $this->world->a->id
        ));
    }

    /**
     * @param array<string, mixed> $changes
     * @return list<string>
     */
    private static function sorted(array $changes): array
    {
        $keys = array_keys($changes);
        sort($keys);
        return $keys;
    }

    private function proof(int $user): string
    {
        [$status, $body] = $this->upload($user, SampleFiles::png(), 'proof.png');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['id'];
    }

    private function setStatus(string $submission, string $status): void
    {
        $this->db->update(
            $this->db->prefix . 'rm_payment_submissions',
            ['status' => $status],
            ['public_id' => $submission]
        );
    }

    private function submissionRow(string $renter): string
    {
        $publicId = '01SBMN' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_payment_submissions', [
            'public_id' => $publicId, 'account_id' => $this->world->a->id, 'renter_id' => $this->renterId($renter),
            'status' => 'clarification_requested', 'claimed_amount' => 5000, 'currency' => 'EGP',
            'paid_on' => '2026-12-01', 'method' => 'cash', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function rows(string $table): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $this->db->prefix . $table,
            $this->world->a->id
        ));
    }

    private function chargeOf(string $renter, string $type): string
    {
        [, $body] = $this->call($this->world->a->user('owner'), 'GET', '/charges', null, [
            'renter_id' => $renter, 'status' => 'open',
        ]);
        foreach ($body['data'] as $charge) {
            if ($charge['type'] === $type) {
                return $charge['id'];
            }
        }
        self::fail('No ' . $type . ' charge.');
    }

    /** @return array{amount: int, currency: string} */
    private function egp(int $amount, string $currency = 'EGP'): array
    {
        return ['amount' => $amount, 'currency' => $currency];
    }

    private function renterRow(string $name): string
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $publicId, 'party_type' => 'individual',
            'full_name' => $name, 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function renterId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $publicId
        ));
    }

    /** A one-year active contract on a new unit: a 10,000 EGP deposit and 5,000 EGP a month from 2027. */
    private function contract(string $renter, string $unitName): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => $unitName, 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status);
        return $id;
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function upload(int $user, string $contents, string $name, ?string $type = null): array
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request(
            'POST',
            '/' . Route::NAMESPACE . ($type === null ? '/documents/payment-proofs' : '/documents')
        );
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        if ($type !== null) {
            $request->set_body_params(['type' => $type]);
        }
        $path = (string) wp_tempnam('rm-test-upload');
        file_put_contents($path, $contents);
        $this->temporary[] = $path;
        $request->set_file_params(['file' => [
            'name' => $name, 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
        ]]);
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    private function root(): Container
    {
        $kernel = Kernel::boot();
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($kernel);
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        ?int $user,
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $key = null
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', 'submissions-test-' . $key);
        }
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $body));
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
