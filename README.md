# Municipal Medication Distribution & Inventory Control System (SICM)

A relational pharmaceutical inventory and dispensation platform designed for municipal public health networks. Built with engine-level integrity guarantees, strict ACID transaction boundaries, and protected audit logging in MariaDB.

<p align="center">
  <img src="src/public/img/DB_distribution_system.svg" alt="System Architecture and Transaction Lifecycle" width="100%">
</p>

---

## Architecture & Core Guarantees

* **FEFO Inventory Dispatching:** Automated First-Expired, First-Out batch allocation via composite indexes `(medicamento_id, fecha_vencimiento, stock_actual)` to eliminate product expiration waste.
* **Dispensation Duplicate Prevention:** Relational constraints and atomic transaction boundaries prevent duplicate monthly medication claims across different health centers.
* **Dynamic RBAC:** Granular role-based access control with decoupled permission mappings (`roles`, `permisos`, `rol_permisos`), allowing dynamic runtime authorization without schema DDL locks.
* **Protected Audit Trail:** Database triggers enforce append-only audit logs (`logs_auditoria`) capturing old/new JSON change history and execution context. Hard deletes are prohibited across operational tables.
* **Normalized Contact Records:** Multi-contact patient records and healthcare facility capabilities are modeled vertically through junction tables rather than serialized lists.

---

## Technology Stack

| Layer | Technology | Key Implementation Details |
| :--- | :--- | :--- |
| **Database** | MariaDB 11.4 / MySQL 8.0 | InnoDB, strict SQL mode, foreign keys, stored routines, automated triggers |
| **Backend** | PHP 8.3 | Native PDO with prepared statements, explicit transaction management (`BEGIN / COMMIT / ROLLBACK`), zero ORM overhead |
| **Frontend** | Vanilla JS (ES6+) + Bootstrap 5.3 | Modular DOM rendering, modal workflows, zero external framework dependencies |
| **Runtime** | Docker & Docker Compose | Unified container (`salud_sicm_app`) with Apache, PHP 8.3, and MariaDB |

---

## Database Architecture

The schema is organized into modular initialization scripts under `docker/mysql/`:

* `01_tables.sql`: Core normalized tables, foreign key constraints, and column-level `CHECK` definitions.
* `02_routines.sql`: Stored procedures encapsulating atomic operations (batch intake, dispensation processing).
* `03_triggers.sql`: Engine-level business rules, inventory adjustments, and protected audit logging.
* `04_views.sql`: Materialized abstractions for active stock, expiration monitoring, and dispensing metrics.
* `05_seeders.sql`: Initial system catalogues, permissions matrix, and development test records.
* `06_privileges.sql`: Principle of least privilege with distinct database roles for application runtime vs. administrative migrations.

---

## Repository Structure

```text
sistema-distribucion/
├── docker/
│   ├── mysql/              # Ordered SQL initialization layers (01 to 06)
│   └── php/                # Dockerfile and Apache/PHP 8.3 configuration
├── docker-compose.yml      # Unified service definition (salud_sicm_app) and volume
├── reset_quickstart.bat    # Quickstart database reset helper (Windows)
├── reset_quickstart.ps1    # Quickstart database reset helper (PowerShell)
├── scripts/                # Backup/restore scripts, DB utilities, and verification tests
└── src/
    ├── actions/            # Request handlers and transactional business logic
    ├── config/             # Database connection handler (PDO singleton)
    ├── helpers/            # Shared authorization, audit, mail, and formatting helpers
    ├── public/             # Stylesheets, client-side scripts, and static assets
    ├── scripts/            # CLI maintenance, seeding, and test scripts
    ├── storage/            # Runtime logs and temporary files
    ├── views/              # Interface views, tabs, modals, and layouts
    ├── index.php           # Application entry point
    └── procesar.php        # Central action dispatcher
```

---

## Getting Started

### Prerequisites

* [Docker](https://www.docker.com/) (version 24.0 or higher)
* [Docker Compose](https://docs.docker.com/compose/) (version 2.20 or higher)

### Setup & Run

1. Clone the repository:
   ```bash
   git clone https://github.com/mikaelpizzi/sistema-distribucion.git
   cd sistema-distribucion
   ```

2. Start the container environment:
   ```bash
   docker compose up -d --build
   ```

3. Access the web interface:
   - URL: `http://localhost:8088`
   - Database Direct Access: `127.0.0.1:3308`

### Default Credentials (Development Environment)

| Role | Email | Password | Scope |
| :--- | :--- | :--- | :--- |
| **Central Administrator** | `admin@salud.gob.ve` | `prueba123` | Global jurisdiction across all network facilities |
| **Pharmacist** | `farmacia.norte@salud.gob.ve` | `prueba123` | Restricted to Northern Ambulatory inventory and dispensation |
| **Sanitary Auditor** | `auditor@salud.gob.ve` | `prueba123` | Read-only inspection of audit logs and system changes |

---

## Development Workflow

This repository follows the **GitFlow** branching strategy:
* `main`: Stable, production-ready baseline.
* `develop`: Active integration branch for all new features, refactoring, and testing.
* `release/*`: Frozen delivery snapshots for formal milestone reviews.

---

## Author

* **Mikael Pizzi** — Computer Engineering / Relational Database Systems
