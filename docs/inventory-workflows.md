# Yardek Coffee — Inventory workflows

## Operating model
- One or more central warehouses supply multiple outlet locations.
- Each outlet has its own stock balance.
- A dedicated transit location holds goods dispatched by the warehouse but not yet accepted by an outlet.
- All quantities are stored in each ingredient's base unit.

## Receipt into central warehouse
1. Create a draft receipt with supplier, destination location, invoice reference and line items.
2. Validate the destination is a central warehouse.
3. On posting, create positive inventory ledger movements and update stock_balances in one database transaction.
4. A posted receipt is immutable. Correct mistakes with a reversal and a replacement receipt.

## Replenishment transfer
1. Outlet or authorized staff creates a draft transfer from central warehouse to outlet.
2. Manager approves the requested quantities.
3. Warehouse dispatches actual quantities. In one database transaction, create a negative movement at the source and a positive movement at the transit location.
4. Outlet counts and confirms actual received quantities. Create a negative transit movement and positive destination movement.
5. Partial receipt is supported. Remaining quantity stays in transit until received or resolved.
6. Do not allow dispatch beyond available source stock or receipt beyond dispatched quantity.

## Stock count and adjustment
1. Open a count session for one location and capture system quantity snapshot.
2. Staff records physical counted quantity.
3. Authorized manager reviews variances and posts the count.
4. Posting creates adjustment_in or adjustment_out ledger movements and updates balances atomically.
5. Never overwrite the movement ledger or silently edit stock_balances.

## Inventory ledger rules
- inventory_movements is append-only after posting.
- Every movement includes document_type, document_id, event_key, actor and timestamp.
- Use idempotency keys and database uniqueness to prevent duplicate posting on retries.
- Lock the affected stock_balances rows during dispatch/adjustment to prevent concurrent overselling.
- Reject negative balances unless a separately approved policy explicitly allows them.
- Preserve unit_cost_base for valuation and COGS calculation.
- Use reversal movements to correct posted records.

## Permissions
- Owner / Head Office: all locations and consolidated reports.
- Inventory Manager: central warehouse and approved outlet locations.
- Store Manager: their assigned outlet; may request stock and perform counts.
- Barista / Cashier: no direct stock adjustments; consumption is posted from approved POS/recipe integration.
- All writes must be authorized server-side; hiding a button is not access control.

## Initial acceptance tests
- Receipt of 10 kg coffee beans increases warehouse stock by 10 kg exactly once.
- Dispatch of 3 kg decreases warehouse by 3 kg and increases transit by 3 kg.
- Receipt of 2.5 kg decreases transit by 2.5 kg and increases outlet stock by 2.5 kg; 0.5 kg remains in transit.
- A repeated dispatch request with the same idempotency key creates no duplicate movement.
- Dispatch beyond available stock is rejected.
- Outlet A cannot read or change Outlet B's stock.
- A posted count creates only the required variance movements.
