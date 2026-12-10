-- Yardek Coffee ERP: inventory core schema
-- PostgreSQL 15+. Apply only to a fresh development database.
BEGIN;

CREATE EXTENSION IF NOT EXISTS pgcrypto;

CREATE TABLE outlets (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  address TEXT,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE inventory_locations (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  code VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  location_type VARCHAR(24) NOT NULL CHECK (location_type IN ('central_warehouse','outlet','transit')),
  outlet_id UUID REFERENCES outlets(id),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  CHECK (
    (location_type = 'outlet' AND outlet_id IS NOT NULL) OR
    (location_type IN ('central_warehouse','transit') AND outlet_id IS NULL)
  )
);

CREATE TABLE units (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL,
  dimension VARCHAR(20) NOT NULL CHECK (dimension IN ('weight','volume','count')),
  is_active BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE ingredients (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  sku VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(80),
  base_unit_id UUID NOT NULL REFERENCES units(id),
  reorder_level NUMERIC(18,3) NOT NULL DEFAULT 0 CHECK (reorder_level >= 0),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE suppliers (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  contact_name VARCHAR(120),
  phone VARCHAR(40),
  email VARCHAR(160),
  address TEXT,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE purchase_receipts (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  receipt_number VARCHAR(40) NOT NULL UNIQUE,
  supplier_id UUID NOT NULL REFERENCES suppliers(id),
  destination_location_id UUID NOT NULL REFERENCES inventory_locations(id),
  supplier_invoice_number VARCHAR(80),
  status VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','posted','cancelled')),
  received_at TIMESTAMPTZ,
  notes TEXT,
  created_by UUID,
  posted_by UUID,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  CHECK ((status = 'draft' AND received_at IS NULL) OR status <> 'draft')
);

CREATE TABLE purchase_receipt_items (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  receipt_id UUID NOT NULL REFERENCES purchase_receipts(id) ON DELETE RESTRICT,
  ingredient_id UUID NOT NULL REFERENCES ingredients(id),
  quantity_base NUMERIC(18,3) NOT NULL CHECK (quantity_base > 0),
  unit_cost_base NUMERIC(18,4) NOT NULL CHECK (unit_cost_base >= 0),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (receipt_id, ingredient_id)
);

CREATE TABLE stock_transfers (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  transfer_number VARCHAR(40) NOT NULL UNIQUE,
  from_location_id UUID NOT NULL REFERENCES inventory_locations(id),
  to_location_id UUID NOT NULL REFERENCES inventory_locations(id),
  transit_location_id UUID NOT NULL REFERENCES inventory_locations(id),
  status VARCHAR(24) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','approved','in_transit','partially_received','received','cancelled')),
  requested_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  approved_at TIMESTAMPTZ,
  dispatched_at TIMESTAMPTZ,
  completed_at TIMESTAMPTZ,
  requested_by UUID,
  approved_by UUID,
  dispatched_by UUID,
  received_by UUID,
  notes TEXT,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  CHECK (from_location_id <> to_location_id),
  CHECK (transit_location_id <> from_location_id AND transit_location_id <> to_location_id)
);

CREATE TABLE stock_transfer_items (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  transfer_id UUID NOT NULL REFERENCES stock_transfers(id) ON DELETE RESTRICT,
  ingredient_id UUID NOT NULL REFERENCES ingredients(id),
  quantity_requested NUMERIC(18,3) NOT NULL CHECK (quantity_requested > 0),
  quantity_dispatched NUMERIC(18,3) NOT NULL DEFAULT 0 CHECK (quantity_dispatched >= 0),
  quantity_received NUMERIC(18,3) NOT NULL DEFAULT 0 CHECK (quantity_received >= 0),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (transfer_id, ingredient_id),
  CHECK (quantity_received <= quantity_dispatched)
);

-- Immutable ledger: one row per ingredient/location/event; positive or negative quantity_delta.
CREATE TABLE inventory_movements (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  location_id UUID NOT NULL REFERENCES inventory_locations(id),
  ingredient_id UUID NOT NULL REFERENCES ingredients(id),
  movement_type VARCHAR(24) NOT NULL CHECK (movement_type IN ('receipt','transfer_dispatch','transfer_receive','adjustment_in','adjustment_out','waste','sale','return','reversal')),
  quantity_delta NUMERIC(18,3) NOT NULL CHECK (quantity_delta <> 0),
  unit_cost_base NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (unit_cost_base >= 0),
  document_type VARCHAR(40) NOT NULL,
  document_id UUID NOT NULL,
  event_key VARCHAR(60) NOT NULL,
  occurred_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  created_by UUID,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (document_type, document_id, event_key, location_id, ingredient_id)
);

-- Transactionally maintained balance cache. Ledger remains the source of truth.
CREATE TABLE stock_balances (
  location_id UUID NOT NULL REFERENCES inventory_locations(id),
  ingredient_id UUID NOT NULL REFERENCES ingredients(id),
  quantity_on_hand NUMERIC(18,3) NOT NULL DEFAULT 0 CHECK (quantity_on_hand >= 0),
  average_unit_cost NUMERIC(18,4) NOT NULL DEFAULT 0 CHECK (average_unit_cost >= 0),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (location_id, ingredient_id)
);

CREATE TABLE stock_counts (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  count_number VARCHAR(40) NOT NULL UNIQUE,
  location_id UUID NOT NULL REFERENCES inventory_locations(id),
  status VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','counting','posted','cancelled')),
  counted_at TIMESTAMPTZ,
  created_by UUID,
  posted_by UUID,
  notes TEXT,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE stock_count_items (
  id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  stock_count_id UUID NOT NULL REFERENCES stock_counts(id) ON DELETE RESTRICT,
  ingredient_id UUID NOT NULL REFERENCES ingredients(id),
  system_quantity NUMERIC(18,3) NOT NULL CHECK (system_quantity >= 0),
  counted_quantity NUMERIC(18,3) NOT NULL CHECK (counted_quantity >= 0),
  variance_quantity NUMERIC(18,3) GENERATED ALWAYS AS (counted_quantity - system_quantity) STORED,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (stock_count_id, ingredient_id)
);

-- Enforce append-only behavior for the stock ledger; corrections must be reversal rows.
CREATE FUNCTION prevent_inventory_movement_mutation() RETURNS trigger AS $
BEGIN
  RAISE EXCEPTION 'inventory_movements is append-only; post a reversal instead';
END;
$ LANGUAGE plpgsql;

CREATE TRIGGER trg_inventory_movements_immutable
BEFORE UPDATE OR DELETE ON inventory_movements
FOR EACH ROW EXECUTE FUNCTION prevent_inventory_movement_mutation();

CREATE INDEX idx_inventory_movements_item_time ON inventory_movements (ingredient_id, occurred_at DESC);
CREATE INDEX idx_inventory_movements_location_time ON inventory_movements (location_id, occurred_at DESC);
CREATE INDEX idx_stock_transfers_status ON stock_transfers (status, requested_at DESC);
CREATE INDEX idx_purchase_receipts_status ON purchase_receipts (status, created_at DESC);
CREATE INDEX idx_stock_counts_location_status ON stock_counts (location_id, status);

COMMIT;
