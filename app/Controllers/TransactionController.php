<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\TransactionModel;

/**
 * Controller transaksi kas (pemasukan, pengeluaran, transfer).
 */
final class TransactionController extends BaseController
{
    public function create(): void
    {
        $me = $this->requireAuth('user');
        $id = (new TransactionModel())->create((int)$me['id'], $this->body());
        $this->json(['ok' => true, 'message' => 'Transaksi berhasil disimpan.', 'id' => $id], 201);
    }

    public function update(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new TransactionModel())->update((int)$me['id'], (int)($d['id'] ?? 0), $d);
        $this->json(['ok' => true, 'message' => 'Transaksi diperbarui dan saldo dikalkulasi ulang.']);
    }

    public function delete(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new TransactionModel())->softDelete((int)$me['id'], (int)($d['id'] ?? 0));
        $this->json(['ok' => true, 'message' => 'Transaksi dibatalkan dan saldo disesuaikan.']);
    }
}
