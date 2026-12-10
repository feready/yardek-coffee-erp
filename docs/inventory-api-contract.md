# Inventory API contract (planned)

Base path: /api/v1  
Authentication: session or bearer token; all writes require server-side authorization.  
Timezone: Asia/Jakarta. Quantities are decimal strings in API payloads to avoid floating-point loss.

## Locations and balances
- GET /inventory/locations
- GET /inventory/balances?location_id=&ingredient_id=
- GET /inventory/movements?location_id=&ingredient_id=&from=&to=

## Receipts
- POST /inventory/receipts
- GET /inventory/receipts/{id}
- POST /inventory/receipts/{id}/post
- POST /inventory/receipts/{id}/reverse

## Transfers
- POST /inventory/transfers
- GET /inventory/transfers/{id}
- POST /inventory/transfers/{id}/approve
- POST /inventory/transfers/{id}/dispatch
- POST /inventory/transfers/{id}/receive
- POST /inventory/transfers/{id}/cancel

## Stock counts
- POST /inventory/counts
- GET /inventory/counts/{id}
- POST /inventory/counts/{id}/items
- POST /inventory/counts/{id}/post

## Example transfer creation
{
  "from_location_id": "uuid",
  "to_location_id": "uuid",
  "items": [
    {"ingredient_id": "uuid", "quantity_requested": "3.000"}
  ],
  "notes": "Replenishment outlet"
}

## Example dispatch
{
  "items": [
    {"ingredient_id": "uuid", "quantity_dispatched": "3.000"}
  ],
  "idempotency_key": "dispatch-transfer-uuid-v1"
}

## Response conventions
- Return document status and generated document number.
- Return balances and ledger movement identifiers after posting.
- Use 409 for invalid state transitions or insufficient stock.
- Use 422 for validation errors.
- Never trust outlet_id or user_id supplied by the client; derive allowed scope from authenticated identity.
