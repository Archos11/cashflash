<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\InvestmentModel;
use App\Services\YahooFinanceService;

/**
 * Controller berita keuangan (Kripto & Saham Indonesia) dari Yahoo Finance API.
 */
final class NewsController extends BaseController
{
    public function index(): void
    {
        $me = $this->requireAuth('user');
        $category = (string)$this->request->query('category', 'all');
        $limit = (int)$this->request->query('limit', 18);
        $force = ($this->request->query('force', '0') === '1');
        $portfolioOnly = ($this->request->query('portfolio', '0') === '1');

        $ownedCrypto = [];
        $ownedStocks = [];
        if (($me['role'] ?? '') === 'user') {
            $investments = new InvestmentModel();
            $ownedCrypto = $investments->listOwnedSymbolsByType((int)$me['id'], 'crypto');
            $ownedStocks = $investments->listOwnedSymbolsByType((int)$me['id'], 'stock');
        }

        $service = new YahooFinanceService($this->config);
        $result = $service->news([
            'category' => $category,
            'owned_crypto' => $ownedCrypto,
            'owned_stocks' => $ownedStocks,
            'limit' => $portfolioOnly ? 30 : $limit,
            'force' => $force,
        ]);

        $items = $result['items'];
        if ($portfolioOnly) {
            $items = array_values(array_filter($items, static fn(array $n): bool => !empty($n['in_portfolio'])));
            $items = array_slice($items, 0, max(4, min(30, $limit)));
        }

        $this->json([
            'ok' => true,
            'news' => $items,
            'owned_crypto' => $ownedCrypto,
            'owned_stocks' => $ownedStocks,
            'source' => $result['source'],
            'fetched_at' => $result['fetched_at'],
            'cached' => $result['cached'],
            'stale' => $result['stale'],
        ]);
    }
}
