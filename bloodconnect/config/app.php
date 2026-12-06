<?php
/**
 * Application Configuration - Hémolia (BloodConnect Bouira)
 * Mohamed Boudiaf Hospital, Bouira, Algeria
 */

declare(strict_types=1);

return [
    'app_name' => 'Hémolia',
    'hospital_name_fr' => 'Établissement Public Hospitalier Mohamed Boudiaf – Bouira',
    'hospital_name_ar' => 'المؤسسة العمومية الاستشفائية محمد بوضياف – البويرة',
    'service_name_fr' => 'Centre de Transfusion Sanguine (CTS)',
    'service_name_ar' => 'مركز حقن الدم',
    'default_lang' => 'fr',
    'supported_langs' => ['fr', 'ar'],
    'timezone' => 'Africa/Algiers',
    'session_name' => 'BLOODCONNECT_SESS',
    'session_lifetime' => 7200,
    'slot_capacity' => 6,
    'time_slots' => [
        '08:30',
        '09:30',
        '10:30',
        '11:30',
        '13:30',
        '14:30',
    ],
    'departments' => [
        'Centre de Transfusion Sanguine (CTS)' => [
            'fr' => 'Centre de Transfusion Sanguine (CTS)',
            'ar' => 'مركز حقن الدم',
        ],
        'Urgences Médico-Chirurgicales' => [
            'fr' => 'Urgences Médico-Chirurgicales (UMC)',
            'ar' => 'مصلحة الاستعجالات الطبية الجراحية',
        ],
        'Chirurgie Générale' => [
            'fr' => 'Chirurgie Générale',
            'ar' => 'مصلحة الجراحة العامة',
        ],
        'Gynécologie-Obstétrique' => [
            'fr' => 'Gynécologie-Obstétrique / Maternité',
            'ar' => 'مصلحة طب النساء والتوليد',
        ],
        'Réanimation & Soins Intensifs' => [
            'fr' => 'Réanimation & Soins Intensifs',
            'ar' => 'مصلحة الإنعاش والعناية المركزة',
        ],
        'Pédiatrie' => [
            'fr' => 'Pédiatrie',
            'ar' => 'مصلحة طب الأطفال',
        ],
        'Médecine Interne' => [
            'fr' => 'Médecine Interne',
            'ar' => 'مصلحة الطب الداخلي',
        ],
        'Hématologie / Oncologie' => [
            'fr' => 'Hématologie / Oncologie',
            'ar' => 'مصلحة أمراض الدم والأورام',
        ],
        'Autre Service' => [
            'fr' => 'Autre Service Hospitalier',
            'ar' => 'مصلحة استشفائية أخرى',
        ],
    ],
];
