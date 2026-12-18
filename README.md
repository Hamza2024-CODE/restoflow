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
- [Mobile Android / iOS Guide](mobile/README.md)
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

## Connect With Me

<div align="center">
  <a href="mailto:boubakarseddikh@gmail.com"><img src="https://img.shields.io/badge/Email-boubakarseddikh%40gmail.com-D14836?style=for-the-badge&logo=gmail&logoColor=white" alt="Email"/></a>
  <a href="https://www.linkedin.com/in/hamza-boubakare-seddike"><img src="https://img.shields.io/badge/LinkedIn-Hamza%20Boubakar%20Seddik-0A66C2?style=for-the-badge&logo=linkedin&logoColor=white" alt="LinkedIn"/></a>
  <a href="https://github.com/Hamza2024-CODE/hamza-Portfolio"><img src="https://img.shields.io/badge/Portfolio-Live%20Platform-009688?style=for-the-badge&logo=github&logoColor=white" alt="Portfolio"/></a>
  <a href="https://hamza-boubakare-seddike.gt.tc/?i=1"><img src="https://img.shields.io/badge/Website-hamza--boubakare--seddike.gt.tc-10B981?style=for-the-badge&logo=google-chrome&logoColor=white" alt="Website"/></a>
</div>

<div align="center">
  <br/>
  <img src="https://github-readme-activity-graph.vercel.app/graph?username=Hamza2024-CODE&theme=vue&hide_border=true&bg_color=0d1117&color=009688&line=10B981&point=009688" width="100%" alt="Activity Graph"/>
  <br/><br/>
  <img src="https://capsule-render.vercel.app/api?type=waving&color=0:009688,100:0d1527&height=120&section=footer&text=&fontSize=0" width="100%"/>
  <br/>
  <sub><strong>Built by Hamza Boubakar Seddik</strong> · Algeria · 2026</sub>
</div>
