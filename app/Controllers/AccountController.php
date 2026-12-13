<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\AccountModel;

/**
 * Controller pengelolaan akun rekening kas, bank, dan e-wallet.
 */
final class AccountController extends BaseController
{
    public function save(): void
    {
        $me = $this->requireAuth('user');
        $id = (new AccountModel())->save((int)$me['id'], $this->body());
        $this->json(['ok' => true, 'message' => 'Akun tersimpan.', 'id' => $id]);
    }

    public function archive(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new AccountModel())->archive((int)$me['id'], (int)($d['id'] ?? 0));
        $this->json(['ok' => true, 'message' => 'Akun diarsipkan.']);
    }
}
