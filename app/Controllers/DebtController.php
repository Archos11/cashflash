<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\DebtModel;

/**
 * Controller catatan hutang, piutang, dan pencatatan cicilan/pelunasan.
 */
final class DebtController extends BaseController
{
    public function save(): void
    {
        $me = $this->requireAuth('user');
        $id = (new DebtModel())->create((int)$me['id'], $this->body());
        $this->json(['ok' => true, 'message' => 'Hutang/piutang dicatat.', 'id' => $id], 201);
    }

    public function payment(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new DebtModel())->recordPayment((int)$me['id'], (int)($d['id'] ?? 0), (int)($d['account_id'] ?? 0), $d['amount'] ?? null);
        $this->json(['ok' => true, 'message' => 'Pembayaran berhasil dicatat.']);
    }
}
