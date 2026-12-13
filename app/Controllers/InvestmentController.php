<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\InvestmentModel;
use App\Services\CryptoService;
use Throwable;
use App\Services\YahooFinanceService;

/**
 * Controller portofolio investasi (Kripto, Saham BEI, Dompet On-chain, & Market Quotes).
 */
final class InvestmentController extends BaseController
{
    public function cryptoPrices(): void
    {
        $this->requireAuth();
        $prices = (new CryptoService($this->config))->getPrices();
        if (empty($prices)) {
            $this->json(['ok' => false, 'message' => 'Harga pasar sedang tidak tersedia. Coba beberapa saat lagi.'], 502);
        }
        $this->json(['ok' => true, 'prices' => $prices, 'source' => 'CoinGecko', 'fetched_at' => date(DATE_ATOM)]);
    }

    public function trade(): void
    {
        $me = $this->requireAuth('user');
        $res = (new InvestmentModel())->recordTrade((int)$me['id'], $this->body(), $this->config);
        $this->json(['ok' => true, 'message' => 'Transaksi investasi dicatat.', 'trade_id' => $res['trade_id'], 'asset_id' => $res['asset_id']]);
    }

    public function stocks(): void
    {
        $me = $this->requireAuth('user');
        $symbols = (new InvestmentModel())->listOwnedSymbolsByType((int)$me['id'], 'stock');
        $service = new YahooFinanceService($this->config);
        $quotes = [];
        $errors = [];

        foreach ($symbols as $ticker) {
            try {
                $quote = $service->quote($ticker);
                $quotes[$quote['ticker']] = $quote;
            } catch (Throwable) {
                $errors[] = $ticker;
            }
        }
        $this->json(['ok' => true, 'quotes' => $quotes, 'unavailable' => $errors, 'fetched_at' => date(DATE_ATOM)]);
    }

    public function stockQuotes(): void
    {
        $this->requireAuth('user');
        $d = $this->body();
        $tickers = $d['tickers'] ?? ($this->request->query('tickers') ?? ['BBCA', 'BBRI', 'TLKM', 'ASII', 'GOTO']);
        if (is_string($tickers)) {
            $tickers = array_filter(array_map('trim', explode(',', $tickers)));
        }

        $service = new YahooFinanceService($this->config);
        $quotes = [];
        $errors = [];
        foreach ($tickers as $ticker) {
            try {
                $quote = $service->quote((string)$ticker);
                $quotes[$quote['ticker']] = $quote;
            } catch (Throwable) {
                $errors[] = (string)$ticker;
            }
        }
        $this->json(['ok' => true, 'quotes' => $quotes, 'unavailable' => $errors, 'fetched_at' => date(DATE_ATOM)]);
    }

    public function stockQuote(): void
    {
        $this->requireAuth('user');
        $d = $this->body();
        $quote = (new YahooFinanceService($this->config))->quote((string)($d['ticker'] ?? ''));
        $this->json(['ok' => true, 'quote' => $quote]);
    }

    public function saveWallet(): void
    {
        $me = $this->requireAuth('user');
        $res = (new InvestmentModel())->saveWatchOnlyWallet((int)$me['id'], $this->body(), $this->config);
        $this->json(['ok' => true, 'message' => $res['message'], 'wallet_id' => $res['wallet_id']]);
    }

    public function saveCryptoHolding(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $d['asset_type'] = 'crypto';
        $res = (new InvestmentModel())->recordTrade((int)$me['id'], $d, $this->config);
        $this->json(['ok' => true, 'message' => 'Kepemilikan aset diperbarui.', 'asset_id' => $res['asset_id']]);
    }

    public function cryptoTrade(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $d['asset_type'] = 'crypto';
        $res = (new InvestmentModel())->recordTrade((int)$me['id'], $d, $this->config);
        $this->json(['ok' => true, 'message' => 'Transaksi kripto dicatat.', 'trade_id' => $res['trade_id'] ?? null]);
    }
}
