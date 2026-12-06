<?php
/**
 * Non-destructive idempotent database migration v2 for BloodConnect - Bouira.
 * Preserves all existing tables, donors, users, stock, requests, appointments, donations, and logs.
 * Usage (CLI only): php database/apply_v2_migration.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
    );
    $stmt->execute([':tbl' => $table, ':col' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function constraintExists(PDO $pdo, string $table, string $constraint): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND CONSTRAINT_NAME = :con'
    );
    $stmt->execute([':tbl' => $table, ':con' => $constraint]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Running non-destructive v2 migration on " . DB_NAME . "...\n";

// 1. Allow donors.blood_group_id to be NULL when blood group is unknown
$colStmt = $pdo->prepare(
    "SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'donors' AND COLUMN_NAME = 'blood_group_id'"
);
$colStmt->execute();
if ($colStmt->fetchColumn() === 'NO') {
    $pdo->exec('ALTER TABLE `donors` MODIFY COLUMN `blood_group_id` TINYINT UNSIGNED DEFAULT NULL');
    echo "Updated donors.blood_group_id to nullable.\n";
}

// 2. Extend donors table with medical history & FNS examination columns
$donorColumns = [
    'has_donated_before' => "ALTER TABLE `donors` ADD COLUMN `has_donated_before` TINYINT(1) NOT NULL DEFAULT 0 AFTER `address`",
    'medications' => "ALTER TABLE `donors` ADD COLUMN `medications` TEXT DEFAULT NULL AFTER `previous_donation_date`",
    'chronic_diseases' => "ALTER TABLE `donors` ADD COLUMN `chronic_diseases` TEXT DEFAULT NULL AFTER `medications`",
    'medical_history' => "ALTER TABLE `donors` ADD COLUMN `medical_history` TEXT DEFAULT NULL AFTER `chronic_diseases`",
    'additional_medical_info' => "ALTER TABLE `donors` ADD COLUMN `additional_medical_info` TEXT DEFAULT NULL AFTER `medical_history`",
    'fns_performed' => "ALTER TABLE `donors` ADD COLUMN `fns_performed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `additional_medical_info`",
    'fns_exam_date' => "ALTER TABLE `donors` ADD COLUMN `fns_exam_date` DATE DEFAULT NULL AFTER `fns_performed`",
    'fns_hemoglobin' => "ALTER TABLE `donors` ADD COLUMN `fns_hemoglobin` DECIMAL(5,2) DEFAULT NULL AFTER `fns_exam_date`",
    'fns_wbc' => "ALTER TABLE `donors` ADD COLUMN `fns_wbc` DECIMAL(6,2) DEFAULT NULL AFTER `fns_hemoglobin`",
    'fns_platelets' => "ALTER TABLE `donors` ADD COLUMN `fns_platelets` INT UNSIGNED DEFAULT NULL AFTER `fns_wbc`",
    'fns_results_summary' => "ALTER TABLE `donors` ADD COLUMN `fns_results_summary` TEXT DEFAULT NULL AFTER `fns_platelets`",
    'fns_report_path' => "ALTER TABLE `donors` ADD COLUMN `fns_report_path` VARCHAR(255) DEFAULT NULL AFTER `fns_results_summary`",
    'fns_report_original_name' => "ALTER TABLE `donors` ADD COLUMN `fns_report_original_name` VARCHAR(255) DEFAULT NULL AFTER `fns_report_path`",
    'fns_verification_status' => "ALTER TABLE `donors` ADD COLUMN `fns_verification_status` ENUM('pending', 'verified', 'requires_review') NOT NULL DEFAULT 'pending' AFTER `fns_report_original_name`",
    'fns_verified_by_admin_id' => "ALTER TABLE `donors` ADD COLUMN `fns_verified_by_admin_id` INT UNSIGNED DEFAULT NULL AFTER `fns_verification_status`",
    'fns_verified_at' => "ALTER TABLE `donors` ADD COLUMN `fns_verified_at` DATETIME DEFAULT NULL AFTER `fns_verified_by_admin_id`",
    'fns_staff_notes' => "ALTER TABLE `donors` ADD COLUMN `fns_staff_notes` TEXT DEFAULT NULL AFTER `fns_verified_at`",
];

foreach ($donorColumns as $col => $sql) {
    if (!columnExists($pdo, 'donors', $col)) {
        $pdo->exec($sql);
        echo "Added donors.$col\n";
    }
}

// Backfill has_donated_before for existing donors who already have previous_donation_date or total_donations > 0
$pdo->exec("UPDATE `donors` SET `has_donated_before` = 1 WHERE `previous_donation_date` IS NOT NULL OR `total_donations` > 0");

if (!constraintExists($pdo, 'donors', 'fk_donor_fns_verified_by')) {
    $pdo->exec(
        'ALTER TABLE `donors`
         ADD CONSTRAINT `fk_donor_fns_verified_by`
         FOREIGN KEY (`fns_verified_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL'
    );
    echo "Added fk_donor_fns_verified_by\n";
}

// 3. Extend administrators with content management permission
if (!columnExists($pdo, 'administrators', 'can_manage_content')) {
    $pdo->exec("ALTER TABLE `administrators` ADD COLUMN `can_manage_content` TINYINT(1) NOT NULL DEFAULT 0 AFTER `can_export_reports`");
    $pdo->exec("UPDATE `administrators` SET `can_manage_content` = 1 WHERE `staff_role` IN ('super_admin', 'blood_bank_manager', 'medical_staff')");
    echo "Added administrators.can_manage_content\n";
}

// 4. Create site_content table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `site_content` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `content_key` VARCHAR(100) NOT NULL,
        `section_group` VARCHAR(50) NOT NULL DEFAULT 'general',
        `label_fr` VARCHAR(160) NOT NULL,
        `label_ar` VARCHAR(160) NOT NULL,
        `title_fr` VARCHAR(255) DEFAULT NULL,
        `title_ar` VARCHAR(255) DEFAULT NULL,
        `body_fr` TEXT DEFAULT NULL,
        `body_ar` TEXT DEFAULT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `updated_by_admin_id` INT UNSIGNED DEFAULT NULL,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_site_content_key` (`content_key`),
        KEY `idx_site_content_group` (`section_group`),
        CONSTRAINT `fk_site_content_admin` FOREIGN KEY (`updated_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// 5. Create site_services table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `site_services` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `slug` VARCHAR(64) NOT NULL,
        `icon_name` VARCHAR(40) NOT NULL DEFAULT 'heart-pulse',
        `title_fr` VARCHAR(160) NOT NULL,
        `title_ar` VARCHAR(160) NOT NULL,
        `description_fr` TEXT NOT NULL,
        `description_ar` TEXT NOT NULL,
        `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `updated_by_admin_id` INT UNSIGNED DEFAULT NULL,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_site_services_slug` (`slug`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// 6. Create announcements table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `announcements` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `title_fr` VARCHAR(200) NOT NULL,
        `title_ar` VARCHAR(200) NOT NULL,
        `body_fr` TEXT NOT NULL,
        `body_ar` TEXT NOT NULL,
        `urgency_level` ENUM('info', 'campaign', 'urgent') NOT NULL DEFAULT 'info',
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_by_admin_id` INT UNSIGNED DEFAULT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_announcements_active` (`is_active`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// Seed default site_content (INSERT IGNORE so existing edits are preserved)
$defaultContent = [
    [
        'hero_main',
        'hero',
        'Titre & message d\'accueil (Hero)',
        'العنوان والرسالة الترحيبية (الواجهة)',
        'Don de Sang',
        'التبرع بالدم',
        'Un geste simple... un impact immense. Rejoignez les donneurs solidaires du Centre de Transfusion Sanguine de l\'Hôpital Mohamed Boudiaf – Bouira.',
        'لفتة بسيطة... أثر عظيم. انضموا إلى المتبرعين المتضامنين بمركز حقن الدم لمستشفى محمد بوضياف – البويرة.',
    ],
    [
        'hero_slogan',
        'hero',
        'Slogan principal (Hero)',
        'الشعار الرئيسي',
        'Ensemble, sauvons des vies.',
        'معاً، نُنقذ الأرواح.',
        'Donner aujourd\'hui... Sauver une vie demain',
        'تبرع اليوم... أنقذ حياة غداً',
    ],
    [
        'about_platform',
        'about',
        'À propos de la plateforme',
        'حول المنصة',
        'Une plateforme hospitalière dédiée à la solidarité et à la sécurité transfusionnelle',
        'منصة استشفائية مخصصة للتضامن والسلامة الصحية لنقل الدم',
        'Développée pour le Centre de Transfusion Sanguine (CTS) de l\'Établissement Public Hospitalier Mohamed Boudiaf – Bouira, notre plateforme coordonne l\'inscription des donneurs volontaires, le suivi des bilans pré-don (FNS), la planification des rendez-vous et la gestion des besoins hospitaliers en toute confidentialité.',
        'تم تطوير هذه المنصة لفائدة مركز حقن الدم بالمؤسسة العمومية الاستشفائية محمد بوضياف – البويرة، لتنسيق تسجيل المتبرعين المتطوعين، متابعة الفحوصات الطبية الأولية (FNS)، حجز المواعيد ومعالجة احتياجات المصالح الاستشفائية بسرية وأمان تام.',
    ],
    [
        'eligibility_conditions',
        'conditions',
        'Conditions d\'éligibilité au don de sang',
        'شروط الأهلية للتبرع بالدم',
        'Critères d\'orientation avant la visite médicale au CTS',
        'معايير التوجيه الأولي قبل الفحص الطبي بالمركز',
        "• Âge compris entre 18 et 65 ans et poids minimum de 50 kg.\n• Être en bonne santé générale le jour du don, sans fièvre ni infection récente.\n• Respecter un délai minimal de 8 semaines entre deux dons (12 semaines pour les femmes).\n• Signaler tout traitement médicamenteux, maladie chronique, intervention chirurgicale ou tatouage récent.\n• Décision finale : l'aptitude médicale est validée exclusivement sur place par le médecin du CTS.",
        "• أن يتراوح العمر بين 18 و65 سنة والوزن لا يقل عن 50 كلغ.\n• التمتع بصحة عامة جيدة يوم التبرع دون حمى أو عدوى حديثة.\n• احترام فاصل زمني لا يقل عن 8 أسابيع بين التبرعات (12 أسبوعاً للنساء).\n• التصريح بأي أدوية حالية أو أمراض مزمنة أو عمليات جراحية أو وشم حديث.\n• القرار النهائي: يتم اعتماد الأهلية الطبية حصرياً من طرف الطبيب المختص بمركز حقن الدم.",
    ],
    [
        'fns_protocol',
        'fns',
        'Protocole d\'examen FNS (NFS) obligatoire',
        'بروتوكول فحص تعداد الدم الكامل (FNS) الإلزامي',
        'Examen FNS (Numération Formule Sanguine) préalable au don',
        'فحص تعداد الدم الكامل (FNS) قبل عملية التبرع',
        "Selon le protocole du CTS de l'Hôpital Mohamed Boudiaf – Bouira, un bilan FNS (Numération Formule Sanguine) est requis avant le don afin d'évaluer l'hémoglobine, les globules blancs et les plaquettes et de garantir la sécurité du donneur comme du receveur.\n\nImportant : le résultat du FNS seul ne suffit pas pour valider définitivement un donneur. L'examen clinique complet et la décision finale relèvent exclusivement du personnel médical qualifié selon les protocoles nationaux de transfusion sanguine.",
        "وفقاً لبروتوكول مركز حقن الدم بمستشفى محمد بوضياف – البويرة، يُشترط إجراء فحص تعداد الدم الكامل (FNS) قبل التبرع لتقييم مستوى الهيموغلوبين وكريات الدم البيضاء والصفائح الدموية، حفاظاً على سلامة المتبرع والمريض.\n\nتنبيه هام: لا يُعد فحص FNS وحده كافياً لإثبات الأهلية النهائية للتبرع؛ إذ تبقى الموافقة الطبية النهائية من اختصاص الطاقم الطبي المؤهل وفق المعايير المعتمدة.",
    ],
    [
        'contact_info',
        'contact',
        'Informations de contact du CTS',
        'معلومات الاتصال بمركز حقن الدم',
        'Hôpital Mohamed Boudiaf – Bouira (CTS)',
        'مستشفى محمد بوضياف – البويرة (مركز حقن الدم)',
        "Adresse : Boulevard Mohamed Boudiaf, 10000 Bouira, Algérie\nTéléphone CTS / Standard : 026 94 01 00\nHoraires d'accueil des donneurs : Samedi – Jeudi, 08h00 – 16h00\nService des Urgences & Garde Transfusionnelle : 24h/24 – 7j/7",
        "العنوان: شارع محمد بوضياف، 10000 البويرة، الجزائر\nهاتف مركز حقن الدم / الاستقبال: 00 01 94 026\nأوقات استقبال المتبرعين: السبت – الخميس، من 08:00 إلى 16:00\nمصلحة الاستعجالات والمناوبة: 24 ساعة / 7 أيام",
    ],
];

$cStmt = $pdo->prepare(
    'INSERT IGNORE INTO `site_content`
     (`content_key`, `section_group`, `label_fr`, `label_ar`, `title_fr`, `title_ar`, `body_fr`, `body_ar`)
     VALUES (:k, :g, :lfr, :lar, :tfr, :tar, :bfr, :bar)'
);
foreach ($defaultContent as $row) {
    $cStmt->execute([
        ':k' => $row[0], ':g' => $row[1], ':lfr' => $row[2], ':lar' => $row[3],
        ':tfr' => $row[4], ':tar' => $row[5], ':bfr' => $row[6], ':bar' => $row[7],
    ]);
}

// Seed default services
$defaultServices = [
    ['collecte-cts', 'droplet', 'Prélèvement & Collecte Sécurisée', 'سحب الدم والتبرع الآمن', 'Accueil chaleureux, matériel stérile à usage unique et prélèvement supervisé par les équipes du CTS.', 'استقبال منظم بمعدات معقمة ذات استعمال وحيد وتحت إشراف الطاقم الطبي المختص.', 1],
    ['bilan-fns', 'microscope', 'Évaluation Médicale & Bilan FNS', 'الفحص الطبي وتحليل FNS', 'Entretien clinique confidentiel et vérification des paramètres biologiques (FNS) avant tout don.', 'استشارة طبية سرية ومراجعة نتائج فحص تعداد الدم الكامل (FNS) قبل التبرع.', 2],
    ['urgences-sang', 'siren', 'Approvisionnement & Urgences', 'تلبية الطلبات الاستعجالية', 'Coordination rapide des poches de sang compatibles pour les urgences, la chirurgie et la maternité.', 'تنسيق سريع لتوفير الزمر الدموية المتوافقة لمصالح الاستعجالات والجراحة والولادة.', 3],
    ['rdv-suivi', 'calendar-heart', 'Rendez-vous & Suivi Donneur', 'المواعيد ومتابعة السجل', 'Planification de créneaux sans attente et accès personnel sécurisé à l\'historique des dons.', 'حجز مواعيد مرنة وتوفير فضاء شخصي آمن لمتابعة سجل التبرعات والمواعيد.', 4],
];

$sStmt = $pdo->prepare(
    'INSERT IGNORE INTO `site_services`
     (`slug`, `icon_name`, `title_fr`, `title_ar`, `description_fr`, `description_ar`, `sort_order`, `is_active`)
     VALUES (:slug, :icon, :tfr, :tar, :dfr, :dar, :ord, 1)'
);
foreach ($defaultServices as $srv) {
    $sStmt->execute([
        ':slug' => $srv[0], ':icon' => $srv[1], ':tfr' => $srv[2], ':tar' => $srv[3],
        ':dfr' => $srv[4], ':dar' => $srv[5], ':ord' => $srv[6],
    ]);
}

// Seed initial hospital announcement only if announcements table is empty
$annCount = (int) $pdo->query('SELECT COUNT(*) FROM `announcements`')->fetchColumn();
if ($annCount === 0) {
    $pdo->prepare(
        'INSERT INTO `announcements` (`title_fr`, `title_ar`, `body_fr`, `body_ar`, `urgency_level`, `is_active`)
         VALUES (:tfr, :tar, :bfr, :bar, :lvl, 1)'
    )->execute([
        ':tfr' => 'Campagne de solidarité au CTS Mohamed Boudiaf – Bouira',
        ':tar' => 'حملة تضامنية للتبرع بالدم بمركز حقن الدم – البويرة',
        ':bfr' => 'Le Centre de Transfusion Sanguine accueille les donneurs volontaires du samedi au jeudi (08h00 – 16h00). Munissez-vous d\'une pièce d\'identité et de votre bilan FNS si disponible.',
        ':bar' => 'يستقبل مركز حقن الدم بمستشفى محمد بوضياف المتبرعين المتطوعين من السبت إلى الخميس (08:00 – 16:00). يرجى إحضار بطاقة الهوية ونتائج فحص FNS إن توفرت.',
        ':lvl' => 'campaign',
    ]);
}

echo "Migration v2 completed successfully.\n";
