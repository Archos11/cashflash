<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\AccountModel;
use App\Models\AdminModel;
use App\Models\DashboardModel;
use App\Models\MonitorModel;
use App\Models\TransactionModel;

/**
 * Controller bootstrap awal dashboard sesuai peran pengguna.
 */
final class AppController extends BaseController
{
    public function bootstrap(): void
    {
        $me = $this->requireAuth();

        if ($me['role'] === 'admin') {
            $counts = (new AdminModel())->dashboardCounts();
            $this->json(['ok' => true, 'user' => $me, 'role' => 'admin', 'counts' => $counts]);
        }

        if ($me['role'] === 'monitor') {
            $monitorModel = new MonitorModel();
            $invite = $monitorModel->ensureInvite((int)$me['id']);
            $links = $monitorModel->listLinksForMonitor((int)$me['id']);
            $this->json(['ok' => true, 'user' => $me, 'role' => 'monitor', 'invite' => $invite, 'links' => $links]);
        }

        $userId = (int)$me['id'];
        $data = (new DashboardModel())->getUserDataset($userId);
        $data['monitor_links'] = (new MonitorModel())->listActiveMonitorsForOwner($userId);
        $totals = (new TransactionModel())->monthlyTotals($userId);

        $this->json([
            'ok' => true,
            'user' => $me,
            'role' => 'user',
            'data' => $data,
            'summary' => [
                'balance' => AccountModel::totalBalance($data['accounts']),
                'income_month' => $totals['income_month'],
                'expense_month' => $totals['expense_month'],
            ],
        ]);
    }
}
