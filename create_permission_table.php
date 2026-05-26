<?php
require_once __DIR__ . '/lib/db.php';
$pdo = get_pdo();

$sql = "
ALTER TABLE permission_requests
ADD COLUMN start_time DATETIME NULL,
ADD COLUMN end_time DATETIME NULL,
ADD COLUMN reason TEXT NULL,
ADD COLUMN approved_by INT NULL,
ADD COLUMN approved_at DATETIME NULL;
";

try {
    $pdo->exec($sql);
    echo "BERHASIL: Struktur permission_requests diperbaiki!";
} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage();
}
