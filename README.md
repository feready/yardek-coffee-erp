# Yardek Coffee ERP

Multi-outlet ERP foundation for Yardek Coffee (5+ outlets).

## Planned modules
- Identity, role-based access, audit trail
- Organization, outlets, registers, operating shifts
- Product catalog, variants and modifiers
- Recipe/BOM and cost calculation
- Inventory ledger, stock counts, transfers, wastage
- Suppliers, purchase orders and goods receiving
- POS orders, payments, refunds, discounts and cash reconciliation
- Finance: cash/bank movements, expenses and management P&L
- Workforce: staff, schedules, attendance and payroll inputs
- Opening/closing checklists and quality control
- Consolidated multi-outlet reports

## Architecture baseline
- Frontend: React + Vite (starter UI)
- Backend: Laravel API (planned)
- Database: PostgreSQL (planned)
- Hosting: Railway
- REST API: /api/v1
- Currency: IDR; timezone: Asia/Jakarta

## Critical data rules
1. Operational records are scoped by outlet.
2. Head-office access aggregates outlets; outlet users see only authorized outlets.
3. Inventory changes use ledger movements; avoid silent quantity edits.
4. Posted financial transactions are auditable; corrections use reversals.
5. Recipe costing includes units, conversions and dated purchase costs.
6. Never commit credentials or secrets.

## Status
Repository bootstrap only. Backend, database, authentication and live payments are not yet implemented.
