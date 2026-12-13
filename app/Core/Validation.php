<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Helper validasi input, panjang string UTF-8, tanggal, dan normalisasi kategori.
 */
final class Validation
{
    public static function textLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    public static function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function normalizeCategory(string $raw, string $type = 'expense'): string
    {
        $trim = trim($raw);
        if ($type === 'transfer') {
            return 'Transfer';
        }
        if (in_array($type, ['opening', 'lock', 'unlock', 'purchase'], true)) {
            return $trim !== '' ? $trim : 'Lainnya';
        }

        $map = [
            'makanan'      => 'Makanan',
            'minuman'      => 'Minuman',
            'transportasi' => 'Transportasi',
            'belanja'      => 'Belanja',
            'tagihan'      => 'Tagihan',
            'gaji'         => 'Gaji',
            'investasi'    => 'Investasi',
            'lainnya'      => 'Lainnya',
        ];
        $lower = strtolower($trim);
        if (isset($map[$lower])) {
            return $map[$lower];
        }

        if (preg_match('/(makan|food|kuliner|snack|jajan|sarapan|lunch|dinner|nasi|ayam|mie|roti|seblak|bakso|soto|martabak)/i', $trim)) {
            return 'Makanan';
        }
        if (preg_match('/(minum|drink|kopi|coffee|tea|teh|boba|jus|juice|air|cafe|kafe|warkop)/i', $trim)) {
            return 'Minuman';
        }
        if (preg_match('/(bensin|pertalite|pertamax|solar|bbm|parkir|tol|ojek|grab|gojek|maxim|trans|tiket|ongkir|kendaraan|servis|service)/i', $trim)) {
            return 'Transportasi';
        }
        if (preg_match('/(tagihan|listrik|pln|pdam|air|wifi|indihome|pulsa|kuota|paket|kos|kost|kontrakan|sewa|bpjs|netflix|spotify|iuran)/i', $trim)) {
            return 'Tagihan';
        }
        if (preg_match('/(investasi|saham|crypto|kripto|reksadana|emas|deposito)/i', $trim)) {
            return 'Investasi';
        }
        if (preg_match('/(gaji|salary|upah|honor|thr|bonus|freelance)/i', $trim)) {
            return 'Gaji';
        }
        if (preg_match('/(belanja|shopping|baju|pakaian|sepatu|fashion|elektronik|gadget|perabot|shopee|tokopedia|lazada|mall)/i', $trim)) {
            return 'Belanja';
        }

        return 'Lainnya';
    }
}
