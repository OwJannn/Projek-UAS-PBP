<?php
/**
 * Helper layanan CS: auto-close tiket jika tidak ada balasan dari user selama N menit
 * setelah pesan terakhir dari CS AI atau CS Admin.
 */

function autoCloseIdleSupportTickets(PDO $pdo, ?int $ticketId = null, int $idleSeconds = 300): int
{
    $idleSeconds = max(60, $idleSeconds);
    $closedCount = 0;

    try {
        $sql = "SELECT st.id
                FROM support_tickets st
                JOIN support_messages last_m ON last_m.id = (
                    SELECT MAX(sm.id) FROM support_messages sm WHERE sm.ticket_id = st.id
                )
                WHERE st.status IN ('ai', 'admin_active')
                  AND last_m.sender_type IN ('ai', 'admin')
                  AND TIMESTAMPDIFF(SECOND, last_m.created_at, NOW()) >= ?";

        $params = [$idleSeconds];
        if ($ticketId !== null && $ticketId > 0) {
            $sql .= " AND st.id = ?";
            $params[] = $ticketId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $idleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($idleIds)) {
            return 0;
        }

        $upd = $pdo->prepare(
            "UPDATE support_tickets
             SET status = 'closed', closed_by = NULL, closed_at = NOW(), updated_at = NOW()
             WHERE id = ? AND status IN ('ai', 'admin_active')"
        );
        $insSys = $pdo->prepare(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message)
             VALUES (?, 'system', NULL, ?)"
        );
        $idleMinutes = (int) round($idleSeconds / 60);
        $sysMsg = "Sesi percakapan ditutup otomatis karena tidak ada balasan dari pengguna selama {$idleMinutes} menit. Silakan buat tiket baru jika masih memerlukan bantuan.";

        foreach ($idleIds as $id) {
            $tid = (int) $id;
            $pdo->beginTransaction();
            $upd->execute([$tid]);
            if ($upd->rowCount() > 0) {
                $insSys->execute([$tid, $sysMsg]);
                $closedCount++;
            }
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    return $closedCount;
}
