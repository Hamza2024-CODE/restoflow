# Restaurant OS (RestoFlow)

Enterprise Multi-Tenant Restaurant SaaS Platform built with **Laravel 12**, **MySQL 8 (InnoDB / UTF8MB4)**, **Vue 3 + TypeScript + Tailwind CSS v4**, and **Flutter**.

## Architecture & Documentation
- [System Architecture](docs/ARCHITECTURE.md)
- [Database Schema & ERD](docs/DATABASE.md)
- [Security Posture & Controls](docs/SECURITY.md)
- [REST API v1 Specification](docs/API_V1.md)
- [Menu Studio Specification](docs/MENU_STUDIO.md)
- [QR System & Table Ordering](docs/QR_SYSTEM.md)
- [Customer Ordering Engine](docs/CUSTOMER_ORDERING.md)
- [Kitchen Display System (KDS)](docs/KITCHEN_DISPLAY.md)
- [Kitchen Stations & Routing](docs/KITCHEN_STATIONS.md)
- [POS System & Financial Architecture](docs/POS_SYSTEM.md)
- [Cash Registers & Ledger Reconciliation](docs/CASH_REGISTER.md)
- [Payments & Refund Workflows](docs/PAYMENTS.md)
- [Customer Invoicing & Credit Notes](docs/INVOICING.md)
- [PDF Generation & Thermal Printing](docs/PDF_AND_THERMAL_PRINTING.md)
- [Subscription Billing Lifecycle](docs/SUBSCRIPTION_BILLING.md)
- [Payment Gateways & Webhooks](docs/PAYMENT_GATEWAYS.md)
- [Official UI/UX Color System](docs/COLOR_SYSTEM.md)
- [10-Phase Delivery Roadmap](docs/PHASE_ROADMAP.md)
- [Deployment Profiles (InfinityFree & VPS)](deploy/README.md)

## Quick Local Start
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```
