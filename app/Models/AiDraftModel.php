<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Model antrian draft transaksi AI Gemini (tabel `draft_ai`).
 */
final class AiDraftModel extends BaseModel
{
    public function resetStuckProcessing(int $userId): void
    {
        $this->db()->prepare(
            "UPDATE draft_ai SET status = 'pending', diperbarui_pada = NOW()
             WHERE id_pengguna = :user AND status = 'processing' AND diperbarui_pada < NOW() - INTERVAL '10 minutes'"
        )->execute(['user' => $userId]);
    }

    public function listPendingByUser(int $userId, int $limit = 10): array
    {
        $stmt = $this->db()->prepare(
            "SELECT id_draft_ai AS id, sumber AS source_type, muatan AS payload, field_kurang AS missing_fields,
                    status, dibuat_pada AS created_at, niat, konteks_pilihan, konflik_konteks
             FROM draft_ai WHERE id_pengguna = :user AND status = 'pending' ORDER BY dibuat_pada DESC LIMIT :lim"
        );
        $stmt->bindValue(':user', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function create(int $userId, string $sourceType, string $text, array $payload, string $intent, string $selectedContext, bool $isAmbiguous): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO draft_ai (id_pengguna, sumber, teks_asli, muatan, field_kurang, niat, konteks_pilihan, konflik_konteks)
             VALUES (:user, :source, :text, CAST(:payload AS jsonb), CAST(:missing AS jsonb), :niat, :konteks, :konflik)
             RETURNING id_draft_ai AS id'
        );
        $stmt->execute([
            'user' => $userId,
            'source' => $sourceType,
            'text' => $text ?: null,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'missing' => json_encode($payload['missing_fields'] ?? [], JSON_UNESCAPED_UNICODE),
            'niat' => $intent,
            'konteks' => $selectedContext,
            'konflik' => $isAmbiguous ? 1 : 0,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function lockPendingAndMarkProcessing(int $draftId, int $userId): ?array
    {
        return $this->transaction(function ($pdo) use ($draftId, $userId): ?array {
            $stmt = $pdo->prepare("SELECT * FROM draft_ai WHERE id_draft_ai = :id AND id_pengguna = :user AND status = 'pending' FOR UPDATE");
            $stmt->execute(['id' => $draftId, 'user' => $userId]);
            $draft = $stmt->fetch();
            if (!$draft) {
                return null;
            }
            $pdo->prepare("UPDATE draft_ai SET status = 'processing', diperbarui_pada = NOW() WHERE id_draft_ai = :id")
                ->execute(['id' => $draftId]);
            return $draft;
        });
    }

    public function markConfirmed(int $draftId, int $userId, ?int $entityId): void
    {
        $this->db()->prepare(
            "UPDATE draft_ai SET status = 'confirmed', id_entitas = :entitas, diperbarui_pada = NOW()
             WHERE id_draft_ai = :id AND id_pengguna = :user"
        )->execute(['entitas' => $entityId, 'id' => $draftId, 'user' => $userId]);
    }

    public function revertToPending(int $draftId, int $userId): void
    {
        $this->db()->prepare(
            "UPDATE draft_ai SET status = 'pending', diperbarui_pada = NOW()
             WHERE id_draft_ai = :id AND id_pengguna = :user AND status = 'processing'"
        )->execute(['id' => $draftId, 'user' => $userId]);
    }

    public function cancel(int $draftId, int $userId): void
    {
        $this->db()->prepare(
            "UPDATE draft_ai SET status = 'cancelled', diperbarui_pada = NOW()
             WHERE id_draft_ai = :id AND id_pengguna = :user AND status = 'pending'"
        )->execute(['id' => $draftId, 'user' => $userId]);
    }
}
