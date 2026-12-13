<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Service integrasi Yahoo Finance untuk harga saham BEI dan berita keuangan (Kripto & Saham Indonesia).
 * Terhubung dengan: config/app.php (konfigurasi yahoo_finance), InvestmentController, NewsController.
 */
final class YahooFinanceService
{
    private const CRYPTO_YAHOO_MAP = [
        'BTC' => 'BTC-USD',
        'ETH' => 'ETH-USD',
        'SOL' => 'SOL-USD',
        'BNB' => 'BNB-USD',
        'SUI' => 'SUI20947-USD',
        'LINK' => 'LINK-USD',
        'AVAX' => 'AVAX-USD',
        'NEAR' => 'NEAR-USD',
        'QNT' => 'QNT-USD',
        'OP' => 'OP-USD',
        'AAVE' => 'AAVE-USD',
        'ONDO' => 'ONDO-USD',
        'UNI' => 'UNI7083-USD',
        'TAO' => 'TAO22974-USD',
        'FIL' => 'FIL-USD',
        'ZEC' => 'ZEC-USD',
    ];

    private const CRYPTO_KEYWORDS = [
        'bitcoin' => 'BTC',
        'btc' => 'BTC',
        'ethereum' => 'ETH',
        'ether' => 'ETH',
        'eth' => 'ETH',
        'solana' => 'SOL',
        'sol' => 'SOL',
        'binance' => 'BNB',
        'bnb' => 'BNB',
        'sui' => 'SUI',
        'chainlink' => 'LINK',
        'avalanche' => 'AVAX',
        'avax' => 'AVAX',
        'near protocol' => 'NEAR',
        'uniswap' => 'UNI',
        'aave' => 'AAVE',
        'ondo' => 'ONDO',
        'hyperliquid' => 'HYPE',
        'bittensor' => 'TAO',
        'filecoin' => 'FIL',
        'zcash' => 'ZEC',
        'crypto' => null,
        'cryptocurrency' => null,
        'blockchain' => null,
        'defi' => null,
        'stablecoin' => null,
        'altcoin' => null,
        'xrp' => 'XRP',
    ];

    private const IDX_KEYWORDS = [
        'bbca' => 'BBCA',
        'bank central asia' => 'BBCA',
        'bca' => 'BBCA',
        'bbri' => 'BBRI',
        'bank rakyat indonesia' => 'BBRI',
        'bri' => 'BBRI',
        'bmri' => 'BMRI',
        'bank mandiri' => 'BMRI',
        'bbni' => 'BBNI',
        'bank negara indonesia' => 'BBNI',
        'tlkm' => 'TLKM',
        'telkom indonesia' => 'TLKM',
        'telekomunikasi indonesia' => 'TLKM',
        'asii' => 'ASII',
        'astra international' => 'ASII',
        'goto' => 'GOTO',
        'gojek' => 'GOTO',
        'tokopedia' => 'GOTO',
        'ihsg' => 'IHSG',
        'jakarta' => 'IHSG',
        'idx' => 'IDX',
        'indonesia' => 'IDX',
        'rupiah' => 'IDR',
        'danantara' => 'IDX',
        'ojk' => 'IDX',
        'dci indonesia' => 'DCII',
    ];

    public function __construct(private array $config) {}

    public function normalisasiTicker(string $ticker): string
    {
        $ticker = strtoupper(trim($ticker));
        $ticker = preg_replace('/\.JK$/', '', $ticker) ?? '';
        if (!preg_match('/^[A-Z0-9]{1,10}$/', $ticker)) {
            throw new InvalidArgumentException('Ticker saham BEI tidak valid. Contoh yang benar: BBCA.');
        }
        return $ticker;
    }

    public function quote(string $ticker): array
    {
        $ticker = $this->normalisasiTicker($ticker);
        $symbol = $ticker . '.JK';
        $cacheFile = $this->cacheFile($symbol);
        $cache = $this->readCache($cacheFile);
        $ttl = (int)$this->config['yahoo_finance']['cache_seconds'];

        if ($cache && (time() - (int)$cache['cached_at']) < $ttl) {
            return $cache['data'] + ['cached' => true, 'stale' => false];
        }

        try {
            $url = $this->config['yahoo_finance']['base_url'] . '/' . rawurlencode($symbol) . '?range=5d&interval=1d';
            $payload = $this->requestJson($url, 'Harga saham tidak dapat dimuat');
            $result = $payload['chart']['result'][0] ?? null;
            $meta = is_array($result) ? ($result['meta'] ?? []) : [];
            $price = $meta['regularMarketPrice'] ?? $meta['previousClose'] ?? null;
            if (!is_numeric($price) || (float)$price <= 0) {
                throw new RuntimeException('Yahoo Finance belum menyediakan harga untuk ticker ini.');
            }
            $previous = $meta['previousClose'] ?? $meta['chartPreviousClose'] ?? $price;
            $previous = is_numeric($previous) && (float)$previous > 0 ? (float)$previous : (float)$price;
            $data = [
                'ticker' => $ticker,
                'symbol' => $symbol,
                'name' => (string)($meta['longName'] ?? $meta['shortName'] ?? $ticker),
                'price' => (float)$price,
                'previous_close' => $previous,
                'change' => (float)$price - $previous,
                'change_percent' => $previous > 0 ? (((float)$price - $previous) / $previous) * 100 : 0.0,
                'currency' => (string)($meta['currency'] ?? 'IDR'),
                'updated_at' => date(DATE_ATOM, (int)($meta['regularMarketTime'] ?? time())),
                'source' => 'Yahoo Finance',
            ];
            $this->writeCache($cacheFile, $data);
            return $data + ['cached' => false, 'stale' => false];
        } catch (Throwable $e) {
            if ($cache) {
                return $cache['data'] + ['cached' => true, 'stale' => true, 'notice' => 'Menampilkan harga terakhir yang tersimpan.'];
            }
            throw $e;
        }
    }

    /**
     * Ambil berita keuangan dari Yahoo Finance sesuai aset Kripto & Saham Indonesia.
     *
     * @param array{
     *   category?: string,
     *   owned_crypto?: string[],
     *   owned_stocks?: string[],
     *   limit?: int,
     *   force?: bool
     * } $options
     */
    public function news(array $options = []): array
    {
        $category = strtolower(trim((string)($options['category'] ?? 'all')));
        if (!in_array($category, ['all', 'crypto', 'stock'], true)) {
            $category = 'all';
        }

        $ownedCrypto = array_values(array_unique(array_filter(array_map(
            static fn($s): string => strtoupper(trim((string)$s)),
            $options['owned_crypto'] ?? []
        ))));
        $ownedStocks = array_values(array_unique(array_filter(array_map(
            static fn($s): string => strtoupper(preg_replace('/\.JK$/', '', trim((string)$s)) ?? ''),
            $options['owned_stocks'] ?? []
        ))));
        $limit = max(4, min(30, (int)($options['limit'] ?? 18)));
        $force = !empty($options['force']);

        $cacheKey = 'news_' . $category . '_' . md5(json_encode([$ownedCrypto, $ownedStocks]));
        $cacheFile = $this->cacheFile($cacheKey);
        $cache = $this->readCache($cacheFile);
        $ttl = (int)($this->config['yahoo_finance']['news_cache_seconds'] ?? 300);

        if (!$force && $cache && (time() - (int)$cache['cached_at']) < $ttl) {
            $items = array_slice($cache['data']['items'] ?? [], 0, $limit);
            return [
                'items' => $items,
                'source' => 'Yahoo Finance',
                'fetched_at' => (string)($cache['data']['fetched_at'] ?? date(DATE_ATOM)),
                'cached' => true,
                'stale' => false,
            ];
        }

        try {
            $cryptoItems = [];
            $stockItems = [];
            $errors = 0;
            $attempts = 0;

            if ($category === 'all' || $category === 'crypto') {
                $attempts++;
                $cryptoItems = $this->dedupeAndSortNews($this->fetchCryptoNews($ownedCrypto, $errors));
            }
            if ($category === 'all' || $category === 'stock') {
                $attempts++;
                $stockItems = $this->dedupeAndSortNews($this->fetchIndonesianStockNews($ownedStocks, $errors));
            }

            if ($category === 'all') {
                $items = $this->balanceNewsCategories($cryptoItems, $stockItems, $limit);
            } else {
                $items = array_merge($cryptoItems, $stockItems);
            }

            if (empty($items) && $errors > 0) {
                throw new RuntimeException('Berita Yahoo Finance sementara tidak dapat dimuat.');
            }

            $payload = [
                'items' => $category === 'all' ? $this->balanceNewsCategories($cryptoItems, $stockItems, 30) : $items,
                'fetched_at' => date(DATE_ATOM),
            ];
            if (!empty($payload['items'])) {
                $this->writeCache($cacheFile, $payload);
            }

            return [
                'items' => array_slice($items, 0, $limit),
                'source' => 'Yahoo Finance',
                'fetched_at' => $payload['fetched_at'],
                'cached' => false,
                'stale' => false,
            ];
        } catch (Throwable $e) {
            if ($cache) {
                return [
                    'items' => array_slice($cache['data']['items'] ?? [], 0, $limit),
                    'source' => 'Yahoo Finance',
                    'fetched_at' => (string)($cache['data']['fetched_at'] ?? date(DATE_ATOM)),
                    'cached' => true,
                    'stale' => true,
                ];
            }
            throw $e;
        }
    }

    /**
     * Ambil berita kripto dari Yahoo Finance Search API & RSS Feed lalu padukan metadata.
     *
     * @param string[] $ownedCrypto
     */
    private function fetchCryptoNews(array $ownedCrypto, int &$errors = 0): array
    {
        $yahooTickers = ['BTC-USD', 'ETH-USD', 'SOL-USD', 'BNB-USD', 'LINK-USD', 'AVAX-USD'];
        foreach ($ownedCrypto as $sym) {
            $mapped = self::CRYPTO_YAHOO_MAP[$sym] ?? ($sym . '-USD');
            if (!in_array($mapped, $yahooTickers, true)) {
                array_unshift($yahooTickers, $mapped);
            }
        }

        $searchEnrichment = [];
        foreach (['Bitcoin', 'Ethereum'] as $q) {
            try {
                $searchItems = $this->fetchSearchNews($q, 6);
                foreach ($searchItems as $si) {
                    $searchEnrichment[$si['id']] = $si;
                }
            } catch (Throwable) {
                $errors++;
            }
        }

        $rssItems = [];
        try {
            $rssItems = $this->fetchRssNews(array_slice($yahooTickers, 0, 10));
        } catch (Throwable) {
            $errors++;
            $rssItems = [];
        }

        $merged = $this->mergeNewsSources($rssItems, $searchEnrichment);
        $filtered = [];

        foreach ($merged as $item) {
            $matched = $this->detectMatchedAssets(
                $item['title'] . ' ' . $item['summary'],
                $item['related_tickers'],
                self::CRYPTO_KEYWORDS,
                'crypto',
                $ownedCrypto
            );
            if ($matched === null) {
                continue;
            }
            $item['category'] = 'crypto';
            $item['matched_assets'] = $matched;
            $item['in_portfolio'] = !empty(array_intersect($matched, $ownedCrypto));
            unset($item['related_tickers']);
            $filtered[] = $item;
        }

        return $filtered;
    }

    /**
     * Ambil berita saham Indonesia (BEI / IDX) dari Yahoo Finance RSS & Search API.
     *
     * @param string[] $ownedStocks
     */
    private function fetchIndonesianStockNews(array $ownedStocks, int &$errors = 0): array
    {
        $idxSymbols = ['BBCA.JK', 'BBRI.JK', 'TLKM.JK', 'ASII.JK', 'GOTO.JK', 'BMRI.JK', 'BBNI.JK', '^JKSE'];
        foreach ($ownedStocks as $ticker) {
            $sym = $ticker . '.JK';
            if (!in_array($sym, $idxSymbols, true)) {
                array_unshift($idxSymbols, $sym);
            }
        }

        $rssItems = [];
        try {
            $rssItems = $this->fetchRssNews(array_slice($idxSymbols, 0, 12));
        } catch (Throwable) {
            $errors++;
            $rssItems = [];
        }

        $searchEnrichment = [];
        foreach (['Bank Rakyat Indonesia', 'Telkom Indonesia'] as $q) {
            try {
                $searchItems = $this->fetchSearchNews($q, 4);
                foreach ($searchItems as $si) {
                    $searchEnrichment[$si['id']] = $si;
                }
            } catch (Throwable) {
                $errors++;
            }
        }

        $merged = $this->mergeNewsSources($rssItems, $searchEnrichment);
        $filtered = [];

        foreach ($merged as $item) {
            $matched = $this->detectMatchedAssets(
                $item['title'] . ' ' . $item['summary'],
                $item['related_tickers'],
                self::IDX_KEYWORDS,
                'stock',
                $ownedStocks
            );
            if ($matched === null) {
                continue;
            }
            $item['category'] = 'stock';
            $item['matched_assets'] = $matched;
            $item['in_portfolio'] = !empty(array_intersect($matched, $ownedStocks));
            unset($item['related_tickers']);
            $filtered[] = $item;
        }

        return $filtered;
    }

    /**
     * Seimbangkan porsi berita Kripto dan Saham Indonesia saat mode "Semua".
     *
     * @param array<int, array<string, mixed>> $crypto
     * @param array<int, array<string, mixed>> $stock
     * @return array<int, array<string, mixed>>
     */
    private function balanceNewsCategories(array $crypto, array $stock, int $limit): array
    {
        $half = (int)ceil($limit / 2);
        $pickedCrypto = array_slice($crypto, 0, $half);
        $pickedStock = array_slice($stock, 0, $limit - count($pickedCrypto));

        $remainingSlots = $limit - count($pickedCrypto) - count($pickedStock);
        if ($remainingSlots > 0) {
            if (count($crypto) > count($pickedCrypto)) {
                $pickedCrypto = array_merge($pickedCrypto, array_slice($crypto, count($pickedCrypto), $remainingSlots));
            } elseif (count($stock) > count($pickedStock)) {
                $pickedStock = array_merge($pickedStock, array_slice($stock, count($pickedStock), $remainingSlots));
            }
        }

        // Interleave secara bergantian agar Kripto & Saham Indonesia tampil proporsional
        $interleaved = [];
        $maxLen = max(count($pickedCrypto), count($pickedStock));
        for ($i = 0; $i < $maxLen; $i++) {
            if (isset($pickedCrypto[$i])) {
                $interleaved[] = $pickedCrypto[$i];
            }
            if (isset($pickedStock[$i])) {
                $interleaved[] = $pickedStock[$i];
            }
        }
        return array_slice($interleaved, 0, $limit);
    }

    /**
     * Gabungkan artikel RSS (punya ringkasan) dengan hasil Search API (punya thumbnail & publisher).
     *
     * @param array<int, array<string, mixed>> $rssItems
     * @param array<string, array<string, mixed>> $searchEnrichment
     * @return array<int, array<string, mixed>>
     */
    private function mergeNewsSources(array $rssItems, array $searchEnrichment): array
    {
        $byId = [];
        foreach ($rssItems as $item) {
            $id = $item['id'];
            if (isset($searchEnrichment[$id])) {
                $extra = $searchEnrichment[$id];
                $item['thumbnail'] = $extra['thumbnail'] ?? $item['thumbnail'];
                if (!empty($extra['publisher'])) {
                    $item['publisher'] = $extra['publisher'];
                }
                if (!empty($extra['related_tickers'])) {
                    $item['related_tickers'] = $extra['related_tickers'];
                }
            }
            $byId[$id] = $item;
        }

        foreach ($searchEnrichment as $id => $extra) {
            if (!isset($byId[$id])) {
                $byId[$id] = $extra;
            }
        }

        return array_values($byId);
    }

    /**
     * Deteksi apakah berita relevan dengan kategori aset dan ekstrak tag simbolnya.
     * Mengembalikan array tag aset jika relevan, atau null jika di luar topik.
     *
     * @param string[] $relatedTickers
     * @param array<string, ?string> $keywordMap
     * @param string[] $ownedSymbols
     * @return string[]|null
     */
    private function detectMatchedAssets(
        string $text,
        array $relatedTickers,
        array $keywordMap,
        string $category,
        array $ownedSymbols
    ): ?array {
        $lower = strtolower($text);
        $tags = [];
        $relevant = false;

        foreach ($relatedTickers as $rt) {
            $rtUpper = strtoupper((string)$rt);
            if ($category === 'crypto' && str_ends_with($rtUpper, '-USD')) {
                $relevant = true;
                $clean = preg_replace('/\d*-USD$/', '', $rtUpper) ?? '';
                if ($clean !== '') {
                    $tags[] = $clean;
                }
            } elseif ($category === 'stock' && (str_ends_with($rtUpper, '.JK') || $rtUpper === '^JKSE')) {
                $relevant = true;
                $tags[] = $rtUpper === '^JKSE' ? 'IHSG' : str_replace('.JK', '', $rtUpper);
            }
        }

        foreach ($keywordMap as $kw => $tag) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $lower)) {
                $relevant = true;
                if ($tag !== null) {
                    $tags[] = $tag;
                }
            }
        }

        foreach ($ownedSymbols as $owned) {
            if ($owned !== '' && preg_match('/\b' . preg_quote(strtolower($owned), '/') . '\b/i', $lower)) {
                $relevant = true;
                $tags[] = $owned;
            }
        }

        if (!$relevant) {
            return null;
        }

        $tags = array_values(array_unique(array_filter($tags)));
        if (empty($tags)) {
            $tags[] = $category === 'crypto' ? 'CRYPTO' : 'IDX';
        }
        return array_slice($tags, 0, 4);
    }

    /**
     * @param string[] $symbols
     * @return array<int, array<string, mixed>>
     */
    private function fetchRssNews(array $symbols): array
    {
        if (empty($symbols)) {
            return [];
        }
        $rssBase = (string)($this->config['yahoo_finance']['rss_url'] ?? 'https://feeds.finance.yahoo.com/rss/2.0/headline');
        $url = $rssBase . '?s=' . rawurlencode(implode(',', $symbols)) . '&region=US&lang=en-US';
        $raw = $this->requestRaw($url, 'application/rss+xml, application/xml, text/xml', 'Berita Yahoo Finance tidak dapat dimuat');

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$xml || !isset($xml->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($xml->channel->item as $node) {
            $title = $this->cleanText((string)$node->title);
            $link = $this->sanitizeUrl((string)$node->link);
            if ($title === '' || $link === null) {
                continue;
            }
            $guid = trim((string)$node->guid);
            $id = $guid !== '' ? $guid : sha1($link);
            $summary = $this->cleanText((string)$node->description);
            if (mb_strlen($summary) > 220) {
                $summary = rtrim(mb_substr($summary, 0, 217)) . '…';
            }
            $pubRaw = trim((string)$node->pubDate);
            $ts = $pubRaw !== '' ? (strtotime($pubRaw) ?: time()) : time();

            $items[] = [
                'id' => $id,
                'title' => $title,
                'summary' => $summary,
                'url' => $link,
                'publisher' => $this->inferPublisherFromUrl($link),
                'published_at' => date(DATE_ATOM, $ts),
                'published_ts' => $ts,
                'thumbnail' => null,
                'related_tickers' => [],
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchSearchNews(string $query, int $count = 6): array
    {
        $searchBase = (string)($this->config['yahoo_finance']['search_url'] ?? 'https://query1.finance.yahoo.com/v1/finance/search');
        $url = $searchBase . '?q=' . rawurlencode($query) . '&newsCount=' . $count . '&quotesCount=1';
        $data = $this->requestJson($url, 'Pencarian berita Yahoo Finance gagal');
        $news = $data['news'] ?? [];
        if (!is_array($news)) {
            return [];
        }

        $items = [];
        foreach ($news as $n) {
            if (!is_array($n)) {
                continue;
            }
            $title = $this->cleanText((string)($n['title'] ?? ''));
            $link = $this->sanitizeUrl((string)($n['link'] ?? ''));
            if ($title === '' || $link === null) {
                continue;
            }
            $ts = (int)($n['providerPublishTime'] ?? time());
            $thumb = $this->extractThumbnail($n['thumbnail'] ?? null);
            $publisher = $this->cleanText((string)($n['publisher'] ?? '')) ?: $this->inferPublisherFromUrl($link);
            $id = trim((string)($n['uuid'] ?? '')) ?: sha1($link);

            $items[] = [
                'id' => $id,
                'title' => $title,
                'summary' => '',
                'url' => $link,
                'publisher' => $publisher,
                'published_at' => date(DATE_ATOM, $ts),
                'published_ts' => $ts,
                'thumbnail' => $thumb,
                'related_tickers' => is_array($n['relatedTickers'] ?? null) ? $n['relatedTickers'] : [],
            ];
        }

        return $items;
    }

    private function extractThumbnail(mixed $thumbnail): ?string
    {
        if (!is_array($thumbnail) || empty($thumbnail['resolutions']) || !is_array($thumbnail['resolutions'])) {
            return null;
        }
        // Pilih resolusi menengah (mis. 140x140 atau original jika tidak ada)
        $chosen = null;
        foreach ($thumbnail['resolutions'] as $res) {
            if (!is_array($res) || empty($res['url'])) {
                continue;
            }
            $url = $this->sanitizeUrl((string)$res['url']);
            if ($url === null) {
                continue;
            }
            $chosen = $url;
            if (($res['tag'] ?? '') === 'original') {
                break;
            }
        }
        return $chosen;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function dedupeAndSortNews(array $items): array
    {
        $seen = [];
        $unique = [];
        foreach ($items as $item) {
            $key = strtolower(preg_replace('/\s+/', ' ', (string)($item['title'] ?? '')) ?? '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $item;
        }

        usort($unique, static function (array $a, array $b): int {
            $portfolioCmp = ((int)!empty($b['in_portfolio'])) <=> ((int)!empty($a['in_portfolio']));
            if ($portfolioCmp !== 0) {
                return $portfolioCmp;
            }
            return ((int)($b['published_ts'] ?? 0)) <=> ((int)($a['published_ts'] ?? 0));
        });

        return $unique;
    }

    private function cleanText(string $raw): string
    {
        $decoded = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/', ' ', $decoded));
    }

    private function sanitizeUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['https', 'http'], true) ? $url : null;
    }

    private function inferPublisherFromUrl(string $url): string
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        return match ($host) {
            'finance.yahoo.com' => 'Yahoo Finance',
            'investing.com' => 'Investing.com',
            'decrypt.co' => 'Decrypt',
            'beincrypto.com' => 'BeInCrypto',
            'coindesk.com' => 'CoinDesk',
            'cointelegraph.com' => 'Cointelegraph',
            'reuters.com' => 'Reuters',
            'bloomberg.com' => 'Bloomberg',
            'fool.com' => 'Motley Fool',
            'ibtimes.com' => 'IBTimes',
            'thestreet.com' => 'TheStreet',
            '247wallst.com' => '24/7 Wall St.',
            'tikr.com' => 'TIKR',
            default => $host !== '' ? ucfirst($host) : 'Yahoo Finance',
        };
    }

    private function requestJson(string $url, string $errorPrefix): array
    {
        $raw = $this->requestRaw($url, 'application/json', $errorPrefix);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Respons Yahoo Finance tidak valid.');
        }
        return $decoded;
    }

    private function requestRaw(string $url, string $accept, string $errorPrefix): string
    {
        $timeout = (int)($this->config['yahoo_finance']['timeout'] ?? 10);
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) CashFlash/1.0';

        if (extension_loaded('curl')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_HTTPHEADER => ['Accept: ' . $accept, 'User-Agent: ' . $ua],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $raw = curl_exec($curl);
            $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            if ($raw === false || $status < 200 || $status >= 300) {
                throw new RuntimeException($errorPrefix . ($error ? ': ' . $error : '.'));
            }
            return (string)$raw;
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => $timeout,
                'header' => "Accept: {$accept}\r\nUser-Agent: {$ua}\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            throw new RuntimeException($errorPrefix . '.');
        }
        return (string)$raw;
    }

    private function cacheFile(string $key): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/cache/yahoo';
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder cache Yahoo Finance tidak dapat dibuat.');
        }
        return $dir . '/' . strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) ?? 'cache') . '.json';
    }

    private function readCache(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) && isset($data['cached_at'], $data['data']) && is_array($data['data']) ? $data : null;
    }

    private function writeCache(string $file, array $data): void
    {
        file_put_contents(
            $file,
            json_encode(['cached_at' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }
}
