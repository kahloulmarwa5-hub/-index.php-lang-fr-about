<?php
/**
 * Appointments API Endpoint (Real-time Slot Availability Check)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
global $appConfig;

$action = $_GET['action'] ?? '';

if ($action === 'slots') {
    $date = cleanStr($_GET['date'] ?? '', 20);
    if (!isValidDateYmd($date) || $date < date('Y-m-d')) {
        jsonResponse(['success' => false, 'message' => __('err_invalid_date_future')], 400);
    }

    $capacity = (int) $appConfig['slot_capacity'];
    $stmt = $pdo->prepare(
        "SELECT time_slot, COUNT(*) AS booked
         FROM appointments
         WHERE appointment_date = :d AND status IN ('Pending', 'Confirmed')
         GROUP BY time_slot"
    );
    $stmt->execute([':d' => $date]);
    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['time_slot']] = (int) $row['booked'];
    }

    $slots = [];
    foreach ($appConfig['time_slots'] as $slot) {
        $booked = $counts[$slot] ?? 0;
        $remaining = max(0, $capacity - $booked);
        $slots[] = [
            'time' => $slot,
            'booked' => $booked,
            'capacity' => $capacity,
            'remaining' => $remaining,
            'available' => $remaining > 0,
        ];
    }

    jsonResponse(['success' => true, 'date' => $date, 'slots' => $slots]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
