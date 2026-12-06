<?php
/**
 * Shared Blood Stock Query & Status Computation Helpers
 */

declare(strict_types=1);

function fetchAllBloodStock(PDO $pdo): array
{
    $sql = 'SELECT bs.id, bs.blood_group_id, bg.code, bg.label_fr, bg.label_ar,
                   bg.can_donate_to, bg.can_receive_from,
                   bs.units_available, bs.target_capacity, bs.low_stock_threshold,
                   bs.critical_threshold, bs.data_source, bs.is_demo_data,
                   bs.notes, bs.updated_at, u.full_name AS updated_by_name
            FROM blood_stock bs
            INNER JOIN blood_groups bg ON bg.id = bs.blood_group_id
            LEFT JOIN administrators a ON a.id = bs.last_updated_by
            LEFT JOIN users u ON u.id = a.user_id
            ORDER BY bg.sort_order ASC';

    $rows = $pdo->query($sql)->fetchAll();

    foreach ($rows as &$row) {
        $units = (int) $row['units_available'];
        $cap = max(1, (int) $row['target_capacity']);
        $crit = (int) $row['critical_threshold'];
        $low = (int) $row['low_stock_threshold'];

        if ($units <= $crit) {
            $status = 'critical';
        } elseif ($units <= $low) {
            $status = 'low';
        } elseif ($units < (int) ceil($cap * 0.7)) {
            $status = 'adequate';
        } else {
            $status = 'optimal';
        }

        $row['computed_status'] = $status;
        $row['fill_percent'] = min(100, (int) round(($units / $cap) * 100));
    }
    unset($row);

    return $rows;
}

function stockStatusLabel(string $status): string
{
    return match ($status) {
        'critical' => __('stock_status_critical'),
        'low' => __('stock_status_low'),
        'optimal' => __('stock_status_optimal'),
        default => __('stock_status_adequate'),
    };
}
