<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    private function privileged($user): bool
    {
        return in_array($user->role, ['owner','head_office','inventory_manager'], true);
    }

    private function canAccessLocation($user, $location): bool
    {
        if ($this->privileged($user)) return true;
        if ($location->location_type !== 'outlet' || !$location->outlet_id) return false;
        return DB::table('user_outlet_access')->where('user_id',$user->id)->where('outlet_id',$location->outlet_id)->exists();
    }

    private function assertLocationAccess($user, string $locationId)
    {
        $location = DB::table('inventory_locations')->where('id',$locationId)->where('is_active',true)->first();
        if (!$location || !$this->canAccessLocation($user,$location)) abort(403,'Anda tidak memiliki akses ke lokasi persediaan ini.');
        return $location;
    }

    private function applyMovement(string $locationId, string $ingredientId, string $type, float $delta, float $cost, string $docType, string $docId, string $eventKey, int $userId): void
    {
        $already = DB::table('inventory_movements')->where([
            'document_type'=>$docType,'document_id'=>$docId,'event_key'=>$eventKey,
            'location_id'=>$locationId,'ingredient_id'=>$ingredientId
        ])->exists();
        if ($already) return;

        DB::table('stock_balances')->insertOrIgnore([
            'location_id'=>$locationId,'ingredient_id'=>$ingredientId,'quantity_on_hand'=>0,
            'average_unit_cost'=>0,'updated_at'=>now()
        ]);
        $balance = DB::table('stock_balances')->where('location_id',$locationId)->where('ingredient_id',$ingredientId)->lockForUpdate()->first();
        $before = (float)$balance->quantity_on_hand;
        $after = $before + $delta;
        if ($after < -0.0005) {
            throw ValidationException::withMessages(['stock'=>["Stok tidak mencukupi. Tersedia {$before}, perubahan {$delta}."]]);
        }
        $average = (float)$balance->average_unit_cost;
        if ($delta > 0) {
            $average = $after > 0 ? (($before * $average) + ($delta * $cost)) / $after : $cost;
        }
        DB::table('inventory_movements')->insert([
            'id'=>(string)Str::uuid(),'location_id'=>$locationId,'ingredient_id'=>$ingredientId,
            'movement_type'=>$type,'quantity_delta'=>$delta,'unit_cost_base'=>$cost,
            'document_type'=>$docType,'document_id'=>$docId,'event_key'=>$eventKey,
            'occurred_at'=>now(),'created_by'=>$userId,'created_at'=>now(),'updated_at'=>now()
        ]);
        DB::table('stock_balances')->where('location_id',$locationId)->where('ingredient_id',$ingredientId)->update([
            'quantity_on_hand'=>max(0,$after),'average_unit_cost'=>$average,'updated_at'=>now()
        ]);
    }

    public function locations(Request $request)
    {
        $user = $request->user();
        $query = DB::table('inventory_locations')->where('is_active',true);
        if (!$this->privileged($user)) {
            $outletIds = DB::table('user_outlet_access')->where('user_id',$user->id)->pluck('outlet_id');
            $query->whereIn('outlet_id',$outletIds)->where('location_type','outlet');
        }
        return response()->json(['data'=>$query->orderBy('name')->get()]);
    }

    public function balances(Request $request)
    {
        $user = $request->user();
        $query = DB::table('stock_balances as b')
            ->join('inventory_locations as l','l.id','=','b.location_id')
            ->join('ingredients as i','i.id','=','b.ingredient_id')
            ->join('units as u','u.id','=','i.base_unit_id')
            ->select('l.id as location_id','l.code as location_code','l.name as location_name','i.id as ingredient_id','i.sku','i.name as ingredient_name','u.code as unit','b.quantity_on_hand','b.average_unit_cost','i.reorder_level');
        if ($request->filled('location_id')) {
            $this->assertLocationAccess($user,$request->string('location_id')->toString());
            $query->where('l.id',$request->string('location_id')->toString());
        } elseif (!$this->privileged($user)) {
            $outletIds = DB::table('user_outlet_access')->where('user_id',$user->id)->pluck('outlet_id');
            $query->whereIn('l.outlet_id',$outletIds)->where('l.location_type','outlet');
        }
        if ($request->filled('ingredient_id')) $query->where('i.id',$request->string('ingredient_id')->toString());
        return response()->json(['data'=>$query->orderBy('l.name')->orderBy('i.name')->paginate(100)]);
    }

    public function movements(Request $request)
    {
        $user = $request->user();
        $query = DB::table('inventory_movements as m')
            ->join('inventory_locations as l','l.id','=','m.location_id')
            ->join('ingredients as i','i.id','=','m.ingredient_id')
            ->select('m.*','l.name as location_name','i.sku','i.name as ingredient_name')
            ->orderByDesc('m.occurred_at');
        if ($request->filled('location_id')) {
            $this->assertLocationAccess($user,$request->string('location_id')->toString());
            $query->where('m.location_id',$request->string('location_id')->toString());
        } elseif (!$this->privileged($user)) {
            $outletIds = DB::table('user_outlet_access')->where('user_id',$user->id)->pluck('outlet_id');
            $locationIds = DB::table('inventory_locations')->whereIn('outlet_id',$outletIds)->pluck('id');
            $query->whereIn('m.location_id',$locationIds);
        }
        if ($request->filled('ingredient_id')) $query->where('m.ingredient_id',$request->string('ingredient_id')->toString());
        return response()->json(['data'=>$query->paginate(100)]);
    }

    public function createTransfer(Request $request)
    {
        $data = $request->validate([
            'to_location_id'=>'required|uuid|exists:inventory_locations,id',
            'items'=>'required|array|min:1',
            'items.*.ingredient_id'=>'required|uuid|exists:ingredients,id',
            'items.*.quantity_requested'=>'required|numeric|gt:0',
            'notes'=>'nullable|string|max:1000'
        ]);
        $user = $request->user();
        $to = DB::table('inventory_locations')->where('id',$data['to_location_id'])->first();
        if (!$to || $to->location_type !== 'outlet' || !$this->canAccessLocation($user,$to)) abort(403,'Outlet tujuan tidak diizinkan.');
        $from = DB::table('inventory_locations')->where('location_type','central_warehouse')->where('is_active',true)->first();
        $transit = DB::table('inventory_locations')->where('location_type','transit')->where('is_active',true)->first();
        if (!$from || !$transit) throw ValidationException::withMessages(['location'=>'Lokasi gudang pusat atau transit belum dikonfigurasi.']);
        $id=(string)Str::uuid();
        DB::transaction(function() use($data,$user,$from,$to,$transit,$id) {
            DB::table('stock_transfers')->insert([
                'id'=>$id,'transfer_number'=>'TRF-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'from_location_id'=>$from->id,'to_location_id'=>$to->id,'transit_location_id'=>$transit->id,
                'status'=>'draft','requested_at'=>now(),'requested_by'=>$user->id,'notes'=>$data['notes']??null,'created_at'=>now(),'updated_at'=>now()
            ]);
            foreach($data['items'] as $item) DB::table('stock_transfer_items')->insert([
                'id'=>(string)Str::uuid(),'transfer_id'=>$id,'ingredient_id'=>$item['ingredient_id'],
                'quantity_requested'=>$item['quantity_requested'],'quantity_dispatched'=>0,'quantity_received'=>0,'created_at'=>now(),'updated_at'=>now()
            ]);
            DB::table('audit_logs')->insert(['user_id'=>$user->id,'action'=>'inventory.transfer.requested','entity_type'=>'stock_transfer','entity_id'=>$id,'metadata'=>json_encode(['items'=>count($data['items'])]),'created_at'=>now()]);
        });
        return response()->json(['message'=>'Permintaan transfer dibuat.','data'=>DB::table('stock_transfers')->where('id',$id)->first()],201);
    }

    public function approveTransfer(Request $request, string $id)
    {
        $updated=DB::table('stock_transfers')->where('id',$id)->where('status','draft')->update(['status'=>'approved','approved_at'=>now(),'approved_by'=>$request->user()->id,'updated_at'=>now()]);
        if (!$updated) return response()->json(['message'=>'Transfer tidak ditemukan atau status bukan draft.'],409);
        return response()->json(['message'=>'Transfer disetujui.']);
    }

    public function dispatchTransfer(Request $request, string $id)
    {
        $data=$request->validate(['items'=>'required|array|min:1','items.*.ingredient_id'=>'required|uuid','items.*.quantity_dispatched'=>'required|numeric|gt:0']);
        $key=$request->header('Idempotency-Key');
        if (!$key) throw ValidationException::withMessages(['Idempotency-Key'=>'Header Idempotency-Key wajib diisi.']);
        $user=$request->user();
        DB::transaction(function() use($id,$data,$key,$user) {
            $transfer=DB::table('stock_transfers')->where('id',$id)->lockForUpdate()->first();
            if (!$transfer || $transfer->status!=='approved') throw ValidationException::withMessages(['transfer'=>'Transfer harus berstatus approved sebelum dikirim.']);
            $event='dispatch:'.$key;
            if (DB::table('inventory_movements')->where('document_type','stock_transfer')->where('document_id',$id)->where('event_key',$event)->exists()) return;
            foreach($data['items'] as $line) {
                $item=DB::table('stock_transfer_items')->where('transfer_id',$id)->where('ingredient_id',$line['ingredient_id'])->lockForUpdate()->first();
                if (!$item) throw ValidationException::withMessages(['items'=>'Bahan baku tidak ada dalam permintaan transfer.']);
                $qty=(float)$line['quantity_dispatched'];
                if ($qty>(float)$item->quantity_requested) throw ValidationException::withMessages(['items'=>'Jumlah kirim melebihi jumlah permintaan.']);
                $balance=DB::table('stock_balances')->where('location_id',$transfer->from_location_id)->where('ingredient_id',$line['ingredient_id'])->lockForUpdate()->first();
                $cost=(float)($balance->average_unit_cost??0);
                $this->applyMovement($transfer->from_location_id,$line['ingredient_id'],'transfer_dispatch',-$qty,$cost,'stock_transfer',$id,$event,$user->id);
                $this->applyMovement($transfer->transit_location_id,$line['ingredient_id'],'transfer_dispatch',$qty,$cost,'stock_transfer',$id,$event,$user->id);
                DB::table('stock_transfer_items')->where('id',$item->id)->update(['quantity_dispatched'=>$qty,'updated_at'=>now()]);
            }
            DB::table('stock_transfers')->where('id',$id)->update(['status'=>'in_transit','dispatched_at'=>now(),'dispatched_by'=>$user->id,'updated_at'=>now()]);
            DB::table('audit_logs')->insert(['user_id'=>$user->id,'action'=>'inventory.transfer.dispatched','entity_type'=>'stock_transfer','entity_id'=>$id,'metadata'=>json_encode(['idempotency_key'=>$key]),'created_at'=>now()]);
        });
        return response()->json(['message'=>'Barang dikirim dan dicatat pada lokasi transit.']);
    }

    public function receiveTransfer(Request $request, string $id)
    {
        $data=$request->validate(['items'=>'required|array|min:1','items.*.ingredient_id'=>'required|uuid','items.*.quantity_received'=>'required|numeric|gt:0']);
        $key=$request->header('Idempotency-Key');
        if (!$key) throw ValidationException::withMessages(['Idempotency-Key'=>'Header Idempotency-Key wajib diisi.']);
        $user=$request->user();
        DB::transaction(function() use($id,$data,$key,$user) {
            $transfer=DB::table('stock_transfers')->where('id',$id)->lockForUpdate()->first();
            if (!$transfer || !in_array($transfer->status,['in_transit','partially_received'],true)) throw ValidationException::withMessages(['transfer'=>'Transfer tidak sedang dalam perjalanan.']);
            $to=DB::table('inventory_locations')->where('id',$transfer->to_location_id)->first();
            if (!$to || !$this->canAccessLocation($user,$to)) abort(403,'Anda tidak memiliki akses ke outlet tujuan.');
            $event='receive:'.$key;
            if (DB::table('inventory_movements')->where('document_type','stock_transfer')->where('document_id',$id)->where('event_key',$event)->exists()) return;
            foreach($data['items'] as $line) {
                $item=DB::table('stock_transfer_items')->where('transfer_id',$id)->where('ingredient_id',$line['ingredient_id'])->lockForUpdate()->first();
                if (!$item) throw ValidationException::withMessages(['items'=>'Bahan baku tidak ada dalam transfer.']);
                $qty=(float)$line['quantity_received'];
                if ($qty>((float)$item->quantity_dispatched-(float)$item->quantity_received)) throw ValidationException::withMessages(['items'=>'Jumlah terima melebihi sisa barang dalam perjalanan.']);
                $balance=DB::table('stock_balances')->where('location_id',$transfer->transit_location_id)->where('ingredient_id',$line['ingredient_id'])->lockForUpdate()->first();
                $cost=(float)($balance->average_unit_cost??0);
                $this->applyMovement($transfer->transit_location_id,$line['ingredient_id'],'transfer_receive',-$qty,$cost,'stock_transfer',$id,$event,$user->id);
                $this->applyMovement($transfer->to_location_id,$line['ingredient_id'],'transfer_receive',$qty,$cost,'stock_transfer',$id,$event,$user->id);
                DB::table('stock_transfer_items')->where('id',$item->id)->update(['quantity_received'=>(float)$item->quantity_received+$qty,'updated_at'=>now()]);
            }
            $remaining=DB::table('stock_transfer_items')->where('transfer_id',$id)->whereColumn('quantity_received','<','quantity_dispatched')->exists();
            DB::table('stock_transfers')->where('id',$id)->update(['status'=>$remaining?'partially_received':'received','completed_at'=>$remaining?null:now(),'received_by'=>$user->id,'updated_at'=>now()]);
            DB::table('audit_logs')->insert(['user_id'=>$user->id,'action'=>'inventory.transfer.received','entity_type'=>'stock_transfer','entity_id'=>$id,'metadata'=>json_encode(['idempotency_key'=>$key]),'created_at'=>now()]);
        });
        return response()->json(['message'=>'Penerimaan outlet berhasil dicatat.']);
    }

    public function createReceipt(Request $request)
    {
        $data=$request->validate(['supplier_id'=>'required|uuid|exists:suppliers,id','items'=>'required|array|min:1','items.*.ingredient_id'=>'required|uuid|exists:ingredients,id','items.*.quantity_base'=>'required|numeric|gt:0','items.*.unit_cost_base'=>'required|numeric|gte:0','supplier_invoice_number'=>'nullable|string|max:80','notes'=>'nullable|string|max:1000']);
        $warehouse=DB::table('inventory_locations')->where('location_type','central_warehouse')->where('is_active',true)->first();
        if (!$warehouse) throw ValidationException::withMessages(['location'=>'Gudang pusat belum dikonfigurasi.']);
        $id=(string)Str::uuid();
        DB::transaction(function() use($data,$warehouse,$id,$request) {
            DB::table('purchase_receipts')->insert(['id'=>$id,'receipt_number'=>'RCV-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),'supplier_id'=>$data['supplier_id'],'destination_location_id'=>$warehouse->id,'supplier_invoice_number'=>$data['supplier_invoice_number']??null,'status'=>'draft','notes'=>$data['notes']??null,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            foreach($data['items'] as $line) DB::table('purchase_receipt_items')->insert(['id'=>(string)Str::uuid(),'receipt_id'=>$id,'ingredient_id'=>$line['ingredient_id'],'quantity_base'=>$line['quantity_base'],'unit_cost_base'=>$line['unit_cost_base'],'created_at'=>now(),'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Draft penerimaan dibuat.','id'=>$id],201);
    }

    public function postReceipt(Request $request, string $id)
    {
        DB::transaction(function() use($request,$id) {
            $receipt=DB::table('purchase_receipts')->where('id',$id)->lockForUpdate()->first();
            if (!$receipt || $receipt->status!=='draft') throw ValidationException::withMessages(['receipt'=>'Penerimaan tidak ditemukan atau bukan draft.']);
            $items=DB::table('purchase_receipt_items')->where('receipt_id',$id)->get();
            if ($items->isEmpty()) throw ValidationException::withMessages(['receipt'=>'Penerimaan belum memiliki item.']);
            foreach($items as $line) $this->applyMovement($receipt->destination_location_id,$line->ingredient_id,'receipt',(float)$line->quantity_base,(float)$line->unit_cost_base,'purchase_receipt',$id,'post',$request->user()->id);
            DB::table('purchase_receipts')->where('id',$id)->update(['status'=>'posted','received_at'=>now(),'posted_by'=>$request->user()->id,'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Penerimaan diposting; stok gudang bertambah.']);
    }

    public function createCount(Request $request)
    {
        $data=$request->validate(['location_id'=>'required|uuid|exists:inventory_locations,id','items'=>'required|array|min:1','items.*.ingredient_id'=>'required|uuid|exists:ingredients,id','items.*.counted_quantity'=>'required|numeric|gte:0','notes'=>'nullable|string|max:1000']);
        $location=$this->assertLocationAccess($request->user(),$data['location_id']);
        $id=(string)Str::uuid();
        DB::transaction(function() use($data,$location,$id,$request) {
            DB::table('stock_counts')->insert(['id'=>$id,'count_number'=>'CNT-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),'location_id'=>$location->id,'status'=>'draft','created_by'=>$request->user()->id,'notes'=>$data['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
            foreach($data['items'] as $line) {
                $balance=DB::table('stock_balances')->where('location_id',$location->id)->where('ingredient_id',$line['ingredient_id'])->first();
                DB::table('stock_count_items')->insert(['id'=>(string)Str::uuid(),'stock_count_id'=>$id,'ingredient_id'=>$line['ingredient_id'],'system_quantity'=>$balance->quantity_on_hand??0,'counted_quantity'=>$line['counted_quantity'],'created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return response()->json(['message'=>'Stock count dibuat.','id'=>$id],201);
    }

    public function postCount(Request $request, string $id)
    {
        DB::transaction(function() use($request,$id) {
            $count=DB::table('stock_counts')->where('id',$id)->lockForUpdate()->first();
            if (!$count || $count->status!=='draft') throw ValidationException::withMessages(['count'=>'Stock count tidak ditemukan atau bukan draft.']);
            $this->assertLocationAccess($request->user(),$count->location_id);
            $items=DB::table('stock_count_items')->where('stock_count_id',$id)->get();
            foreach($items as $line) {
                $variance=(float)$line->counted_quantity-(float)$line->system_quantity;
                if (abs($variance)<0.0005) continue;
                $balance=DB::table('stock_balances')->where('location_id',$count->location_id)->where('ingredient_id',$line->ingredient_id)->first();
                $cost=(float)($balance->average_unit_cost??0);
                $this->applyMovement($count->location_id,$line->ingredient_id,$variance>0?'adjustment_in':'adjustment_out',$variance,$cost,'stock_count',$id,'post',$request->user()->id);
            }
            DB::table('stock_counts')->where('id',$id)->update(['status'=>'posted','counted_at'=>now(),'posted_by'=>$request->user()->id,'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Stock count diposting dan selisih stok disesuaikan.']);
    }
}
