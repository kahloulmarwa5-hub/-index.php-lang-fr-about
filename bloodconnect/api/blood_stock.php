<?php
/**
 * Public Blood Stock JSON API (Read-Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/stock_helpers.php';

$pdo = getDBConnection();
$rows = fetchAllBloodStock($pdo);

jsonResponse([
    'success' => true,
    'hospital' => 'Mohamed Boudiaf Hospital - Bouira',
    'stock' => $rows,
]);
