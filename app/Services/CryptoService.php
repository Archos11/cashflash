<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service data pasar kripto dan pengecekan saldo on-chain wallet.
 * Menyimpan cache harga pasar dan mengambil saldo on-chain BTC, ETH, SOL, SUI.
 */
final class CryptoService
{
    public const SUPPORTED_COINS = [
        'BTC' => [
            'id' => 'bitcoin',
            'symbol' => 'BTC',
            'name' => 'Bitcoin',
            'pair' => 'BINANCE:BTCUSDT',
            'narrative' => 'Digital Gold, Store of Value, Institutional Adoption.',
            'chain' => 'Bitcoin',
        ],
        'ETH' => [
            'id' => 'ethereum',
            'symbol' => 'ETH',
            'name' => 'Ethereum',
            'pair' => 'BINANCE:ETHUSDT',
            'narrative' => 'Smart Contract, DeFi, RWA, Tokenization.',
            'chain' => 'Ethereum',
        ],
        'SOL' => [
            'id' => 'solana',
            'symbol' => 'SOL',
            'name' => 'Solana',
            'pair' => 'BINANCE:SOLUSDT',
            'narrative' => 'High-Performance Blockchain, Payments, DeFi.',
            'chain' => 'Solana',
        ],
        'BNB' => [
            'id' => 'binancecoin',
            'symbol' => 'BNB',
            'name' => 'BNB',
            'pair' => 'BINANCE:BNBUSDT',
            'narrative' => 'Exchange Ecosystem, DeFi, On-chain Economy.',
            'chain' => null,
        ],
        'SUI' => [
            'id' => 'sui',
            'symbol' => 'SUI',
            'name' => 'Sui',
            'pair' => 'BINANCE:SUIUSDT',
            'narrative' => 'Move Language, Object-Centric Blockchain, Consumer Applications.',
            'chain' => 'Sui',
        ],
        'LINK' => [
            'id' => 'chainlink',
            'symbol' => 'LINK',
            'name' => 'Chainlink',
            'pair' => 'BINANCE:LINKUSDT',
            'narrative' => 'Oracle, RWA, Cross-chain Interoperability.',
            'chain' => null,
        ],
        'AVAX' => [
            'id' => 'avalanche-2',
            'symbol' => 'AVAX',
            'name' => 'Avalanche',
            'pair' => 'BINANCE:AVAXUSDT',
            'narrative' => 'Institutional Blockchain, Custom Networks, RWA.',
            'chain' => null,
        ],
        'NEAR' => [
            'id' => 'near',
            'symbol' => 'NEAR',
            'name' => 'NEAR Protocol',
            'pair' => 'BINANCE:NEARUSDT',
            'narrative' => 'Chain Abstraction, AI, User Experience.',
            'chain' => null,
        ],
        'QNT' => [
            'id' => 'quant-network',
            'symbol' => 'QNT',
            'name' => 'Quant Network',
            'pair' => 'BINANCE:QNTUSDT',
            'narrative' => 'Enterprise Blockchain Interoperability, Overledger, Institutional Finance.',
            'chain' => null,
        ],
        'OP' => [
            'id' => 'optimism',
            'symbol' => 'OP',
            'name' => 'Optimism',
            'pair' => 'BINANCE:OPUSDT',
            'narrative' => 'Superchain, Modular Blockchain, Ethereum Layer 2.',
            'chain' => null,
        ],
        'AAVE' => [
            'id' => 'aave',
            'symbol' => 'AAVE',
            'name' => 'Aave',
            'pair' => 'BINANCE:AAVEUSDT',
            'narrative' => 'Decentralized Lending, On-chain Credit.',
            'chain' => null,
        ],
        'ONDO' => [
            'id' => 'ondo-finance',
            'symbol' => 'ONDO',
            'name' => 'Ondo Finance',
            'pair' => 'BYBIT:ONDOUSDT',
            'narrative' => 'Real World Assets (RWA), Tokenized Treasury.',
            'chain' => null,
        ],
        'HYPE' => [
            'id' => 'hyperliquid',
            'symbol' => 'HYPE',
            'name' => 'Hyperliquid',
            'pair' => 'BYBIT:HYPEUSDT',
            'narrative' => 'Decentralized Exchange, On-chain Trading, Perpetual Markets.',
            'chain' => null,
        ],
        'UNI' => [
            'id' => 'uniswap',
            'symbol' => 'UNI',
            'name' => 'Uniswap',
            'pair' => 'BINANCE:UNIUSDT',
            'narrative' => 'Decentralized Exchange, Liquidity Infrastructure.',
            'chain' => null,
        ],
        'MORPHO' => [
            'id' => 'morpho',
            'symbol' => 'MORPHO',
            'name' => 'Morpho',
            'pair' => 'BYBIT:MORPHOUSDT',
            'narrative' => 'DeFi Lending Infrastructure, Capital Efficiency.',
            'chain' => null,
        ],
        'TAO' => [
            'id' => 'bittensor',
            'symbol' => 'TAO',
            'name' => 'Bittensor',
            'pair' => 'BINANCE:TAOUSDT',
            'narrative' => 'Decentralized AI, Machine Intelligence.',
            'chain' => null,
        ],
        'RENDER' => [
            'id' => 'render-token',
            'symbol' => 'RENDER',
            'name' => 'Render Network',
            'pair' => 'BINANCE:RENDERUSDT',
            'narrative' => 'Decentralized GPU, AI Compute, 3D Rendering.',
            'chain' => null,
        ],
        'AKT' => [
            'id' => 'akash-network',
            'symbol' => 'AKT',
            'name' => 'Akash Network',
            'pair' => 'GATEIO:AKTUSDT',
            'narrative' => 'Decentralized Cloud Computing, GPU Marketplace.',
            'chain' => null,
        ],
        'FIL' => [
            'id' => 'filecoin',
            'symbol' => 'FIL',
            'name' => 'Filecoin',
            'pair' => 'BINANCE:FILUSDT',
            'narrative' => 'Decentralized Storage, Data Infrastructure.',
            'chain' => null,
        ],
        'ZEC' => [
            'id' => 'zcash',
            'symbol' => 'ZEC',
            'name' => 'Zcash',
            'pair' => 'BINANCE:ZECUSDT',
            'narrative' => 'Privacy, Zero-Knowledge Cryptography.',
            'chain' => null,
        ],
    ];

    public function __construct(private array $config) {}

    public function getCoin(string $symbol): ?array
    {
        return self::SUPPORTED_COINS[strtoupper(trim($symbol))] ?? null;
    }

    public function getPrices(): array
    {
        $cacheDir = dirname(__DIR__, 2) . '/storage/private/cache/crypto';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0770, true);
        }
        $cacheFile = $cacheDir . '/prices.json';

        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $cached = json_decode((string)$raw, true);
            if (is_array($cached) && (time() - ($cached['time'] ?? 0)) < 60) {
                return $cached['data'];
            }
        }

        $ids = array_column(self::SUPPORTED_COINS, 'id');
        $base = ($this->config['coingecko']['base_url'] ?? 'https://api.coingecko.com/api/v3') . '/simple/price?ids=' . implode(',', $ids) . '&vs_currencies=usd,idr&include_24hr_change=true&include_last_updated_at=true';
        $headers = "Accept: application/json\r\nUser-Agent: CashFlash/1.0\r\n";
        if (!empty($this->config['coingecko']['key'])) {
            $headers .= 'x-cg-demo-api-key: ' . $this->config['coingecko']['key'] . "\r\n";
        }

        $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'header' => $headers]]);
        $res = @file_get_contents($base, false, $ctx);
        $data = json_decode((string)$res, true);

        if (is_array($data) && !empty($data)) {
            @file_put_contents($cacheFile, json_encode(['time' => time(), 'data' => $data], JSON_PRETTY_PRINT));
            return $data;
        }

        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $cached = json_decode((string)$raw, true);
            if (is_array($cached['data'] ?? null)) return $cached['data'];
        }

        return [];
    }

    /**
     * Ambil saldo on-chain untuk chain BTC, ETH, SOL, SUI.
     */
    public function getWalletBalance(string $chain, string $address): ?float
    {
        $chainNorm = strtolower(trim($chain));
        $address = trim($address);

        return match ($chainNorm) {
            'btc', 'bitcoin' => $this->getBtcBalance($address),
            'eth', 'ethereum' => $this->getEthBalance($address),
            'sol', 'solana' => $this->getSolBalance($address),
            'sui' => $this->getSuiBalance($address),
            default => null,
        };
    }

    private function getBtcBalance(string $address): ?float
    {
        $ch = curl_init('https://blockchain.info/q/addressbalance/' . rawurlencode($address));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['User-Agent: CashFlash/1.0'],
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && is_numeric($res)) {
            return (float)$res / 1e8;
        }
        return null;
    }

    private function getEthBalance(string $address): ?float
    {
        $payload = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'eth_getBalance',
            'params' => [$address, 'latest'],
        ]);

        $ch = curl_init('https://ethereum-rpc.publicnode.com');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: CashFlash/1.0'],
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && is_string($res)) {
            $data = json_decode($res, true);
            $hex = ltrim($data['result'] ?? '', '0x');
            if ($hex !== '') {
                $dec = '0';
                for ($i = 0, $len = strlen($hex); $i < $len; $i++) {
                    $dec = bcadd(bcmul($dec, '16'), (string)hexdec($hex[$i]));
                }
                return (float)bcdiv($dec, '1000000000000000000', 8);
            }
        }
        return null;
    }

    private function getSolBalance(string $address): ?float
    {
        $payload = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'getBalance',
            'params' => [$address],
        ]);

        $ch = curl_init('https://api.mainnet-beta.solana.com');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: CashFlash/1.0'],
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && is_string($res)) {
            $data = json_decode($res, true);
            if (isset($data['result']['value'])) {
                return (float)$data['result']['value'] / 1e9;
            }
        }
        return null;
    }

    private function getSuiBalance(string $address): ?float
    {
        $query = json_encode([
            'query' => sprintf('{ address(address: "%s") { balance(coinType: "0x2::sui::SUI") { totalBalance } } }', addslashes($address)),
        ]);

        $ch = curl_init('https://graphql.mainnet.sui.io/graphql');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $query,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: CashFlash/1.0'],
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && is_string($res)) {
            $data = json_decode($res, true);
            $total = $data['data']['address']['balance']['totalBalance'] ?? null;
            if ($total !== null && is_numeric($total)) {
                return (float)bcdiv((string)$total, '1000000000', 9);
            }
        }
        return null;
    }
}
