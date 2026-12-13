<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;
use App\Services\CryptoService;
use App\Services\YahooFinanceService;

/**
 * Model dompet kripto, aset investasi (kripto & saham), dan transaksi investasi.
 */
final class InvestmentModel extends BaseModel
{
    private TransactionModel $transactions;

    public function __construct(?TransactionModel $transactions = null)
    {
        $this->transactions = $transactions ?? new TransactionModel();
    }

    public function listWalletsByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_dompet_kripto AS id, jaringan AS chain, alamat AS address, label, dibuat_pada AS created_at
             FROM dompet_kripto WHERE id_pengguna = :user ORDER BY dibuat_pada DESC'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listAssetsByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_aset_investasi AS id, id_dompet_kripto AS wallet_id, jenis_aset AS asset_type,
                    simbol AS symbol, simbol_yahoo AS yahoo_symbol, simbol_tradingview AS tradingview_symbol,
                    nama AS name, jumlah_unit AS quantity, harga_beli_rata AS average_buy_price,
                    harga_beli_rata AS average_buy_price_usd, mata_uang AS currency
             FROM aset_investasi WHERE id_pengguna = :user AND jumlah_unit > 0 ORDER BY jenis_aset, nama'
        );
        $stmt->execute(['user' => $userId]);
        $assetRows = $stmt->fetchAll();

        $cgMap = [];
        foreach (CryptoService::SUPPORTED_COINS as $sym => $meta) {
            $cgMap[$sym] = $meta['id'];
        }
        foreach ($assetRows as &$ar) {
            if (($ar['asset_type'] ?? '') === 'crypto') {
                $ar['coingecko_id'] = $cgMap[strtoupper((string)($ar['symbol'] ?? ''))] ?? strtolower((string)($ar['symbol'] ?? ''));
            }
        }
        unset($ar);

        return $assetRows;
    }

    public function listTradesByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT ti.id_transaksi_investasi AS id, ti.id_aset_investasi AS investment_asset_id, ti.sisi AS side,
                    ti.jumlah_unit AS quantity, ti.harga_satuan AS price, ti.harga_satuan AS price_usd,
                    ti.biaya AS fee, ti.biaya AS fee_usd, ti.mata_uang AS currency,
                    ti.untung_rugi_realisasi AS realized_pnl, ti.sumber AS source, ti.dilakukan_pada AS traded_at,
                    ti.catatan AS note, ai.jenis_aset AS asset_type, ai.simbol AS symbol, ai.nama AS name
             FROM transaksi_investasi ti
             JOIN aset_investasi ai ON ai.id_aset_investasi = ti.id_aset_investasi
             WHERE ti.id_pengguna = :user ORDER BY ti.dilakukan_pada DESC LIMIT 100'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listOwnedSymbolsByType(int $userId, string $assetType): array
    {
        $stmt = $this->db()->prepare(
            'SELECT DISTINCT simbol FROM aset_investasi WHERE id_pengguna = :user AND jenis_aset = :type AND jumlah_unit > 0 ORDER BY simbol'
        );
        $stmt->execute(['user' => $userId, 'type' => $assetType]);
        return array_map('strval', array_column($stmt->fetchAll(), 'simbol'));
    }

    public function recordTrade(int $userId, array $d, array $config): array
    {
        $jenis = (string)($d['asset_type'] ?? 'crypto');
        if (!in_array($jenis, ['crypto', 'stock'], true)) {
            Response::fail('Jenis investasi tidak valid.');
        }
        $side = (string)($d['side'] ?? '');
        if (!in_array($side, ['buy', 'sell'], true)) {
            Response::fail('Pilih transaksi beli atau jual.');
        }
        $accountId = (int)($d['account_id'] ?? 0);
        if ($accountId <= 0) {
            Response::fail('Pilih rekening sumber atau penerima dana.');
        }

        $walletId = $jenis === 'crypto' && !empty($d['wallet_id']) ? (int)$d['wallet_id'] : null;
        if ($walletId !== null) {
            $walletCheck = $this->db()->prepare('SELECT 1 FROM dompet_kripto WHERE id_dompet_kripto = :id AND id_pengguna = :user');
            $walletCheck->execute(['id' => $walletId, 'user' => $userId]);
            if ($walletCheck->fetchColumn() === false) {
                Response::fail('Dompet kripto tidak ditemukan atau bukan milik Anda.', 404);
            }
        }
        $price = filter_var($d['price'] ?? ($jenis === 'stock' ? ($d['price_idr'] ?? null) : ($d['price_usd'] ?? null)), FILTER_VALIDATE_FLOAT);
        $fee = filter_var($d['fee'] ?? ($jenis === 'stock' ? ($d['fee_idr'] ?? 0) : ($d['fee_usd'] ?? 0)), FILTER_VALIDATE_FLOAT);
        if ($price === false || $price <= 0 || $fee === false || $fee < 0) {
            Response::fail('Harga atau biaya transaksi tidak valid.');
        }

        if ($jenis === 'stock') {
            $symbol = (new YahooFinanceService($config))->normalisasiTicker((string)($d['symbol'] ?? ''));
            if (!preg_match('/^[1-9][0-9]*$/', (string)($d['lots'] ?? ''))) {
                Response::fail('Jumlah lot saham harus bilangan bulat lebih dari nol.');
            }
            $qty = (float)((int)$d['lots'] * 100);
            $name = trim((string)($d['name'] ?? '')) ?: $symbol;
            $yahoo = $symbol . '.JK';
            $tradingView = 'IDX:' . $symbol;
            $currency = 'IDR';
        } else {
            $cryptoService = new CryptoService($config);
            $symbol = strtoupper(trim((string)($d['symbol'] ?? '')));
            $coin = $cryptoService->getCoin($symbol);
            if (!$coin) {
                Response::fail('Aset kripto tidak didukung.');
            }
            $qty = filter_var($d['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($qty === false || $qty <= 0) {
                Response::fail('Jumlah aset kripto harus lebih dari nol.');
            }
            $name = $coin['name'];
            $tradingView = $coin['pair'];
            $yahoo = null;
            $currency = 'USD';
        }

        // Nominal kas dihitung server-side. Klien tidak boleh mengirim amount_idr
        // secara bebas (dulu bisa membeli aset dengan kas Rp1.000).
        $rate = max(1.0, (float)($config['fx']['usd_idr'] ?? 16000));
        $cashAmount = $jenis === 'stock'
            ? ($qty * (float)$price) + ($side === 'buy' ? (float)$fee : -(float)$fee)
            : (($qty * (float)$price) + ($side === 'buy' ? (float)$fee : -(float)$fee)) * $rate;
        $cashAmount = round($cashAmount, 2);
        if (!is_finite($cashAmount) || $cashAmount <= 0 || $cashAmount > 999999999999) {
            Response::fail('Nominal rekening dalam Rupiah tidak valid.');
        }

        $tradeDate = trim((string)($d['trade_date'] ?? date('Y-m-d')));
        if (!Validation::validDate($tradeDate)) {
            Response::fail('Tanggal transaksi investasi tidak valid.');
        }
        $source = (string)($d['source'] ?? 'manual');
        if (!in_array($source, ['manual', 'ai_text', 'ai_voice'], true)) {
            $source = 'manual';
        }

        $result = $this->transaction(function ($pdo) use ($userId, $walletId, $jenis, $symbol, $side, $qty, $price, $fee, $yahoo, $tradingView, $name, $currency, $cashAmount, $accountId, $tradeDate, $source, $d): array {
            $find = $pdo->prepare(
                'SELECT id_aset_investasi AS id, jumlah_unit AS quantity, harga_beli_rata AS average_price
                 FROM aset_investasi
                 WHERE id_pengguna = :user AND COALESCE(id_dompet_kripto, 0) = COALESCE(:wallet, 0)
                   AND jenis_aset = :type AND simbol = :symbol FOR UPDATE'
            );
            $find->execute(['user' => $userId, 'wallet' => $walletId, 'type' => $jenis, 'symbol' => $symbol]);
            $asset = $find->fetch();

            if (!$asset && $side === 'sell') {
                Response::fail('Belum ada kepemilikan ' . $symbol . ' yang dapat dijual.');
            }
            if (!$asset) {
                $create = $pdo->prepare(
                    'INSERT INTO aset_investasi (id_pengguna, id_dompet_kripto, jenis_aset, simbol, simbol_yahoo, simbol_tradingview, nama, jumlah_unit, harga_beli_rata, mata_uang)
                     VALUES (:user, :wallet, :type, :symbol, :yahoo, :tradingview, :name, 0, 0, :currency) RETURNING id_aset_investasi'
                );
                $create->execute([
                    'user' => $userId,
                    'wallet' => $walletId,
                    'type' => $jenis,
                    'symbol' => $symbol,
                    'yahoo' => $yahoo,
                    'tradingview' => $tradingView,
                    'name' => $name,
                    'currency' => $currency,
                ]);
                $assetId = (int)$create->fetchColumn();
                $oldQty = 0.0;
                $oldAverage = 0.0;
            } else {
                $assetId = (int)$asset['id'];
                $oldQty = (float)$asset['quantity'];
                $oldAverage = (float)$asset['average_price'];
            }

            if ($side === 'sell' && $qty > $oldQty) {
                Response::fail('Jumlah jual melebihi kepemilikan saat ini.');
            }

            $newQty = $side === 'buy' ? $oldQty + $qty : $oldQty - $qty;
            $newAverage = $side === 'buy'
                ? (($oldQty * $oldAverage) + ($qty * (float)$price) + (float)$fee) / $newQty
                : ($newQty > 0 ? $oldAverage : 0.0);
            $realized = $side === 'sell' ? (($qty * ((float)$price - $oldAverage)) - (float)$fee) : null;

            $pdo->prepare('UPDATE aset_investasi SET jumlah_unit = :quantity, harga_beli_rata = :average, diperbarui_pada = NOW() WHERE id_aset_investasi = :id')
                ->execute(['quantity' => $newQty, 'average' => $newAverage, 'id' => $assetId]);

            $note = trim((string)($d['note'] ?? ''));
            $unitText = $jenis === 'stock' ? ((int)($qty / 100) . ' lot') : rtrim(rtrim(number_format($qty, 8, '.', ''), '0'), '.');
            $cashId = $this->transactions->create($userId, [
                'type' => $side === 'buy' ? 'expense' : 'income',
                'category' => 'Investasi',
                'amount' => round((float)$cashAmount, 2),
                'account_id' => $accountId,
                'occurred_at' => $tradeDate,
                'description' => ($side === 'buy' ? 'Beli ' : 'Jual ') . $symbol . ' (' . $unitText . ')' . ($note !== '' ? ' - ' . $note : ''),
                'source' => $source,
            ]);

            $trade = $pdo->prepare(
                'INSERT INTO transaksi_investasi (id_pengguna, id_aset_investasi, id_akun, id_transaksi_kas, sisi, jumlah_unit, harga_satuan, biaya, mata_uang, untung_rugi_realisasi, sumber, dilakukan_pada, catatan)
                 VALUES (:user, :asset, :account, :cash, :side, :quantity, :price, :fee, :currency, :pnl, :source, :traded_at, :note)
                 RETURNING id_transaksi_investasi'
            );
            $trade->execute([
                'user' => $userId,
                'asset' => $assetId,
                'account' => $accountId,
                'cash' => $cashId,
                'side' => $side,
                'quantity' => $qty,
                'price' => $price,
                'fee' => $fee,
                'currency' => $currency,
                'pnl' => $realized,
                'source' => $source,
                'traded_at' => $tradeDate . ' 12:00:00+07',
                'note' => $note ?: null,
            ]);
            $tradeId = (int)$trade->fetchColumn();

            return ['asset_id' => $assetId, 'trade_id' => $tradeId];
        });

        Auth::auditLog($userId, 'investment.trade_recorded', 'aset_investasi', $result['asset_id'], ['type' => $jenis, 'side' => $side, 'quantity' => $qty]);
        return $result;
    }

    public function saveWatchOnlyWallet(int $userId, array $d, array $config): array
    {
        $chain = trim((string)($d['chain'] ?? ''));
        $address = trim((string)($d['address'] ?? ''));
        $label = trim((string)($d['label'] ?? 'Watch-only wallet'));

        if ($chain === '' || Validation::textLength($chain) > 40 || $address === '' || Validation::textLength($address) > 180) {
            Response::fail('Jaringan dan public address wajib diisi.');
        }
        if (preg_match('/^(0x)?[0-9a-fA-F]{64,}$/', $address)) {
            Response::fail('Format ini tampak seperti private key. Masukkan hanya alamat publik wallet, jangan pernah private key.');
        }

        $pdo = $this->db();
        $stmt = $pdo->prepare(
            'INSERT INTO dompet_kripto (id_pengguna, jaringan, alamat, label)
             VALUES (:user, :chain, :address, :label)
             ON CONFLICT (id_pengguna, jaringan, alamat) DO UPDATE SET label = EXCLUDED.label
             RETURNING id_dompet_kripto AS id'
        );
        $stmt->execute(['user' => $userId, 'chain' => $chain, 'address' => $address, 'label' => $label ?: 'Watch-only wallet']);
        $walletId = (int)$stmt->fetchColumn();
        Auth::auditLog($userId, 'crypto.wallet_added', 'crypto_wallet', $walletId);

        $chainMap = [
            'bitcoin' => 'BTC',
            'btc' => 'BTC',
            'ethereum' => 'ETH',
            'eth' => 'ETH',
            'solana' => 'SOL',
            'sol' => 'SOL',
            'sui' => 'SUI',
        ];
        $targetSymbol = $chainMap[strtolower($chain)] ?? null;

        $importedMsg = 'Alamat publik ditambahkan sebagai watch-only.';
        if ($targetSymbol !== null) {
            $crypto = new CryptoService($config);
            $balance = $crypto->getWalletBalance($targetSymbol, $address);

            if ($balance !== null && $balance > 0) {
                $coin = $crypto->getCoin($targetSymbol);
                $prices = $crypto->getPrices();
                $cgId = $coin['id'] ?? strtolower($targetSymbol);
                $priceUsd = (float)($prices[$cgId]['usd'] ?? 0);
                $priceIdr = (float)($prices[$cgId]['idr'] ?? ($priceUsd * 16000));
                $totalIdr = round($balance * $priceIdr, 2);

                $insAsset = $pdo->prepare(
                    "INSERT INTO aset_investasi (id_pengguna, id_dompet_kripto, jenis_aset, simbol, simbol_tradingview, nama, jumlah_unit, harga_beli_rata, mata_uang)
                     VALUES (:user, :wallet, 'crypto', :symbol, :tv, :name, :qty, :avg, 'USD')
                     ON CONFLICT (id_pengguna, cakupan_dompet, jenis_aset, simbol)
                     DO UPDATE SET jumlah_unit = EXCLUDED.jumlah_unit, harga_beli_rata = EXCLUDED.harga_beli_rata, diperbarui_pada = NOW()"
                );
                $insAsset->execute([
                    'user' => $userId,
                    'wallet' => $walletId,
                    'symbol' => $targetSymbol,
                    'tv' => $coin['pair'],
                    'name' => $coin['name'],
                    'qty' => $balance,
                    'avg' => $priceUsd,
                ]);

                $accName = mb_substr("Dompet {$targetSymbol} (" . ($label ?: 'Watch-only') . ')', 0, 100);
                $findAcc = $pdo->prepare('SELECT id_akun, saldo FROM akun WHERE id_pengguna = :user AND nama = :name');
                $findAcc->execute(['user' => $userId, 'name' => $accName]);
                $existingAcc = $findAcc->fetch();

                if (!$existingAcc) {
                    $insAcc = $pdo->prepare(
                        "INSERT INTO akun (id_pengguna, nama, jenis_akun, saldo, nomor_akun, ikon)
                         VALUES (:user, :name, 'other', :saldo, :num, 'bi-wallet2') RETURNING id_akun"
                    );
                    $insAcc->execute([
                        'user' => $userId,
                        'name' => $accName,
                        'saldo' => $totalIdr,
                        'num' => mb_substr($address, 0, 80),
                    ]);
                    $accId = (int)$insAcc->fetchColumn();
                    $pdo->prepare(
                        "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, tanggal, sumber)
                         VALUES (:user, 'opening', 'Investasi', :desc, :amount, :account, CURRENT_DATE, 'import')"
                    )->execute([
                        'user' => $userId,
                        'desc' => "Saldo awal import dompet {$targetSymbol} ({$balance} {$targetSymbol})",
                        'amount' => $totalIdr,
                        'account' => $accId,
                    ]);
                } else {
                    $accId = (int)$existingAcc['id_akun'];
                    $diff = $totalIdr - (float)$existingAcc['saldo'];
                    if (abs($diff) >= 0.01) {
                        $pdo->prepare('UPDATE akun SET saldo = :saldo, diperbarui_pada = NOW() WHERE id_akun = :id')
                            ->execute(['saldo' => $totalIdr, 'id' => $accId]);
                        $pdo->prepare(
                            "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, tanggal, sumber)
                             VALUES (:user, :type, 'Investasi', :desc, :amount, :account, CURRENT_DATE, 'import')"
                        )->execute([
                            'user' => $userId,
                            'type' => $diff > 0 ? 'income' : 'expense',
                            'desc' => "Penyesuaian saldo import dompet {$targetSymbol} ({$balance} {$targetSymbol})",
                            'amount' => abs($diff),
                            'account' => $accId,
                        ]);
                    }
                }

                $fmtIdr = 'Rp ' . number_format($totalIdr, 0, ',', '.');
                $importedMsg = "Dompet berhasil diimport. Saldo on-chain {$balance} {$targetSymbol} ({$fmtIdr}) ditambahkan ke aset dan kas akun.";
            } elseif ($balance === 0.0) {
                $importedMsg = "Dompet berhasil diimport. Saldo on-chain saat ini 0 {$targetSymbol}.";
            }
        }

        return ['message' => $importedMsg, 'wallet_id' => $walletId];
    }
}
