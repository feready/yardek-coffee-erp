<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
 public function up(): void {
  DB::unprepared("CREATE OR REPLACE FUNCTION yardek_prevent_inventory_movement_mutation() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'inventory_movements is append-only; create a reversal movement instead'; END; $$ LANGUAGE plpgsql;");
  DB::unprepared("CREATE TRIGGER yardek_inventory_movements_immutable BEFORE UPDATE OR DELETE ON inventory_movements FOR EACH ROW EXECUTE FUNCTION yardek_prevent_inventory_movement_mutation();");
 }
 public function down(): void {
  DB::unprepared("DROP TRIGGER IF EXISTS yardek_inventory_movements_immutable ON inventory_movements;");
  DB::unprepared("DROP FUNCTION IF EXISTS yardek_prevent_inventory_movement_mutation();");
 }
};
