<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\BudgetModel;

/**
 * Controller anggaran bulanan per kategori.
 */
final class BudgetController extends BaseController
{
    public function save(): void
    {
        $me = $this->requireAuth('user');
        $id = (new BudgetModel())->save((int)$me['id'], $this->body());
        $this->json(['ok' => true, 'message' => 'Anggaran disimpan.', 'id' => $id]);
    }

    public function copyPrevious(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $count = (new BudgetModel())->copyPreviousMonth((int)$me['id'], (string)($d['month'] ?? ''));
        $this->json(['ok' => true, 'copied' => $count, 'message' => $count . ' kategori anggaran disalin dari bulan sebelumnya.']);
    }
}
