<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\SavingModel;

/**
 * Controller target tabungan dan mutasi dana terkunci.
 */
final class SavingController extends BaseController
{
    public function save(): void
    {
        $me = $this->requireAuth('user');
        $id = (new SavingModel())->create((int)$me['id'], $this->body());
        $this->json(['ok' => true, 'message' => 'Target tabungan dibuat.', 'id' => $id], 201);
    }

    public function contribute(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new SavingModel())->contribute((int)$me['id'], (int)($d['id'] ?? 0), (int)($d['account_id'] ?? 0), $d['amount'] ?? null);
        $this->json(['ok' => true, 'message' => 'Setoran tabungan berhasil dipindahkan dari saldo rekening.']);
    }

    public function withdraw(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new SavingModel())->withdraw((int)$me['id'], (int)($d['id'] ?? 0), (int)($d['account_id'] ?? 0), $d['amount'] ?? null);
        $this->json(['ok' => true, 'message' => 'Dana tabungan berhasil dicairkan ke rekening pilihan.']);
    }

    public function purchase(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $res = (new SavingModel())->purchase((int)$me['id'], (int)($d['id'] ?? 0));
        $msg = $res['remaining_amount'] > 0
            ? 'Target tabungan berhasil dibeli. Sisa saldo tabungan tetap tersimpan.'
            : 'Target tabungan berhasil dibeli.';
        $this->json(['ok' => true, 'message' => $msg] + $res);
    }
}
