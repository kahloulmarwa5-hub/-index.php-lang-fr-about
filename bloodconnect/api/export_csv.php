<?php
/**
 * Authorized Staff CSV Report Exporter (CSRF + RBAC + CSV Injection Protection)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/init.php';

$pdo = getDBConnection();
$staffUser = requireStaff($pdo, 'can_export_reports');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('admin/reports.php');
}
requireValidCsrf();

$dataset = cleanStr($_POST['dataset'] ?? '', 40);
$allowed = ['donors', 'stock', 'requests', 'donations'];
if (!in_array($dataset, $allowed, true)) {
    setFlash('error', __('err_required_fields'));
    redirectTo('admin/reports.php');
}

logActivity($pdo, 'CSV_EXPORT', "Export CSV du jeu de données : {$dataset}", $dataset, null);

$filename = 'bloodconnect_' . $dataset . '_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache');

$out = fopen('php://output', 'w');
// UTF-8 BOM for Excel French/Arabic compatibility
fwrite($out, "\xEF\xBB\xBF");

if ($dataset === 'stock') {
    fputcsv($out, ['Blood Group', 'Units Available', 'Target Capacity', 'Data Source', 'Updated At']);
    $rows = $pdo->query(
        'SELECT bg.code, bs.units_available, bs.target_capacity, bs.data_source, bs.updated_at
         FROM blood_stock bs INNER JOIN blood_groups bg ON bg.id = bs.blood_group_id
         ORDER BY bg.sort_order ASC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, array_map('csvSafeCell', $r));
    }
} elseif ($dataset === 'donors') {
    fputcsv($out, ['Donor Ref', 'Full Name', 'Blood Group', 'Wilaya', 'Municipality', 'Available', 'Medical Eligibility', 'FNS Status', 'Total Donations']);
    $rows = $pdo->query(
        'SELECT d.donor_reference, d.full_name, COALESCE(bg.code, "Unknown") AS blood_code, d.wilaya, d.municipality, d.is_available, d.medical_eligibility_status, d.fns_verification_status, d.total_donations
         FROM donors d LEFT JOIN blood_groups bg ON bg.id = d.blood_group_id
         ORDER BY d.created_at DESC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, array_map('csvSafeCell', $r));
    }
} elseif ($dataset === 'requests') {
    fputcsv($out, ['Request Ref', 'Patient Ref', 'Blood Group', 'Units Requested', 'Units Approved', 'Department', 'Urgency', 'Needed Date', 'Status']);
    $rows = $pdo->query(
        'SELECT br.request_reference, br.patient_reference, bg.code, br.units_requested, br.units_approved, br.department, br.urgency, br.needed_date, br.status
         FROM blood_requests br INNER JOIN blood_groups bg ON bg.id = br.blood_group_id
         ORDER BY br.created_at DESC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, array_map('csvSafeCell', $r));
    }
} elseif ($dataset === 'donations') {
    fputcsv($out, ['Donation Ref', 'Donor Ref', 'Blood Group', 'Date', 'Volume (ml)', 'Status', 'Department', 'Recorded By']);
    $rows = $pdo->query(
        'SELECT dn.donation_reference, d.donor_reference, bg.code, dn.donation_date, dn.volume_ml, dn.status, dn.department, u.full_name
         FROM donations dn
         INNER JOIN donors d ON d.id = dn.donor_id
         INNER JOIN blood_groups bg ON bg.id = dn.blood_group_id
         INNER JOIN administrators a ON a.id = dn.recorded_by_admin_id
         INNER JOIN users u ON u.id = a.user_id
         ORDER BY dn.donation_date DESC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, array_map('csvSafeCell', $r));
    }
}

fclose($out);
exit;
