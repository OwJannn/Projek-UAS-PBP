<?php

/**
 * Mencatat riwayat percobaan/aktivitas klaim ke tabel claim_logs.
 */
function catatLogKlaim(PDO $pdo, int $userId, int $itemId, string $statusPercobaan): bool {
    try {
        $sql = "INSERT INTO claim_logs (user_id, item_id, status_percobaan, waktu_percobaan) 
                VALUES (:user_id, :item_id, :status_percobaan, NOW())";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':user_id'          => $userId,
            ':item_id'          => $itemId,
            ':status_percobaan' => $statusPercobaan
        ]);
    } catch (PDOException $e) {
        error_log("Gagal mencatat claim_log: " . $e->getMessage());
        return false;
    }
}