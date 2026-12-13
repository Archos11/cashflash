<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Kelas dasar Model untuk akses PDO PostgreSQL dan transaksi atomik aman.
 */
abstract class BaseModel
{
    protected function db(): PDO
    {
        return Database::connection();
    }

    /**
     * Jalankan callback dalam transaksi DB; mendukung nested transaction dengan aman.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    protected function transaction(callable $callback): mixed
    {
        $pdo = $this->db();
        $isNested = $pdo->inTransaction();
        if (!$isNested) {
            $pdo->beginTransaction();
        }
        try {
            $result = $callback($pdo);
            if (!$isNested && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if (!$isNested && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
