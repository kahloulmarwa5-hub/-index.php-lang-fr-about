# BloodConnect – Bouira
**Plateforme Hospitalière de Gestion des Dons de Sang**  
**Établissement Public Hospitalier Mohamed Boudiaf – Bouira, Algérie**

---

## 1. Architecture du Projet
```text
bloodconnect/
├── index.php                 # Page d'accueil bilingue (FR/AR) avec ECG, stats & aperçu du stock
├── login.php                 # Connexion Donneur
├── logout.php                # Déconnexion sécurisée (POST + CSRF)
├── dashboard/index.php       # Espace personnel du donneur
├── donors/
│   ├── register.php          # Inscription donneur (validation client + serveur, pas d'auto-éligibilité)
│   └── search.php            # Recherche multi-critères (personnel autorisé uniquement)
├── blood-stock/index.php     # Affichage public des 8 groupes sanguins (distinction Démo / Vérifié)
├── requests/index.php        # Soumission & suivi de demandes de sang
├── appointments/index.php    # Prise de rendez-vous & vérification temps réel des créneaux
├── history/index.php         # Historique personnel des dons (accès restreint au donneur connecté)
├── admin/
│   ├── login.php             # Portail sécurisé du personnel hospitalier
│   ├── index.php             # Vue d'ensemble & graphiques mensuels
│   ├── donors.php            # Gestion des donneurs & évaluation médicale CTS
│   ├── stock.php             # Mises à jour transactionnelles du stock & mouvements
│   ├── requests.php          # Révision des demandes & déduction atomique optionnelle
│   ├── appointments.php      # Confirmation, replanification & suivi des rendez-vous
│   ├── donations.php         # Enregistrement des dons & incrémentation vérifiée
│   ├── reports.php           # Statistiques mensuelles & exports CSV
│   ├── staff.php             # Gestion des comptes & permissions du personnel
│   ├── logs.php              # Journal d'audit de sécurité
│   └── settings.php          # Changement de mot de passe
├── api/
│   ├── appointments.php      # Vérification temps réel de disponibilité des créneaux
│   ├── blood_stock.php       # API JSON lecture seule du stock MySQL
│   └── export_csv.php        # Export CSV sécurisé (RBAC + CSRF + anti-injection CSV)
├── config/
│   ├── app.php               # Configuration générale, créneaux, services hospitaliers
│   └── database.php          # Connexion PDO MySQL sécurisée
├── includes/                 # Core sécurité, CSRF, RBAC, audit, i18n (FR/AR), wilayas & communes
├── assets/                   # CSS3, JS ES6+ Vanilla et illustrations SVG
└── database/bloodconnect.sql # Schéma complet (10 tables) + données de démonstration
```

---

## 2. Installation pas à pas sous XAMPP (Windows)

### Étape 1 : Copier le projet
Copiez le dossier `bloodconnect` dans votre répertoire web XAMPP :
`C:\xampp\htdocs\bloodconnect`

### Étape 2 : Démarrer Apache et MySQL
1. Ouvrez **XAMPP Control Panel**.
2. Cliquez sur **Start** pour **Apache** et **Start** pour **MySQL**.

### Étape 3 : Importer la base de données via phpMyAdmin
1. Ouvrez `http://localhost/phpmyadmin` dans votre navigateur.
2. Cliquez sur l'onglet **Importer** (Import).
3. Sélectionnez le fichier `bloodconnect/database/bloodconnect.sql`.
4. Cliquez sur **Exécuter** (Go).
   - Cela crée automatiquement la base `bloodconnect_bouira` avec les 10 tables (`users`, `donors`, `administrators`, `blood_groups`, `blood_stock`, `blood_stock_movements`, `blood_requests`, `appointments`, `donations`, `activity_logs`) et les données initiales marquées comme **données de démonstration**.

### Étape 4 : Vérifier la configuration PDO
Vérifiez `bloodconnect/config/database.php` (par défaut pour XAMPP) :
- `DB_HOST`: `127.0.0.1`
- `DB_PORT`: `3306`
- `DB_NAME`: `bloodconnect_bouira`
- `DB_USER`: `root`
- `DB_PASS`: `""` (vide par défaut sous XAMPP)

### Étape 5 : Accéder à l'application
Ouvrez votre navigateur à l'adresse :
`http://localhost/bloodconnect/`

---

## 3. Comptes de Démonstration (à modifier en production)
| Rôle | E-mail | Mot de passe | Portail |
| :--- | :--- | :--- | :--- |
| Super Admin CTS | `admin@hopital-bouira.dz` | `Admin@Bouira2026!` | `admin/login.php` |
| Personnel Médical CTS | `cts.staff@hopital-bouira.dz` | `Staff@Bouira2026!` | `admin/login.php` |
| Donneur (Démo) | `karim.donor@example.dz` | `Donor@Bouira2026!` | `login.php` |

---

## 4. Règles Médicales & Sécurité Implémentées
- **Aucune auto-détermination médicale** : lors de l'inscription d'un donneur, le statut est obligatoirement enregistré à `pending_staff_assessment`. Seul le personnel médical autorisé valide l'aptitude sur place.
- **Transparence des stocks** : les données initiales sont explicitement marquées `demonstration` (`Données de Démonstration`). Dès qu'un membre du personnel valide l'inventaire dans `admin/stock.php` ou enregistre un don qualifié, la source passe à `verified_hospital` (`Inventaire Vérifié CTS`).
- **Sécurité** : `password_hash()` (bcrypt), requêtes préparées PDO (`ATTR_EMULATE_PREPARES => false`), jetons CSRF sur tous les formulaires et appels mutatifs, sessions `HttpOnly` + `SameSite=Lax` avec régénération d'ID à la connexion, échappement XSS (`htmlspecialchars`), protection contre l'injection de formules CSV, et journalisation complète dans `activity_logs`.
