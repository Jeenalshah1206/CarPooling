<?php
/**
 * Run schema.sql (and optional v2 migration) against the Carpooling database.
 * Execute once: php database/migrate.php
 */
require_once __DIR__ . '/../includes/db.php';

$pdo = db();

$sql = file_get_contents(__DIR__ . '/schema.sql');
$pdo->exec($sql);

echo "Schema applied.\n";

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "Tables in Carpooling: " . (empty($tables) ? "(none)" : implode(', ', $tables)) . "\n";

foreach ($tables as $t) {
    $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    echo "  $t: $count rows\n";
}
