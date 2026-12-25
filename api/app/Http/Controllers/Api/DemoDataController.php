<?php

namespace App\\Http\\Controllers\\Api;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class DemoDataController extends Controller
{
    public function seed(Request $request)
    {
        $user = $request->user();
        $now = now();
        $units = DB::table('units')->pluck('id','code');
        $suppliers = [
            ['code'=>'DMY-SUP-01','name'=>'DEMO - Roastery Nusantara','contact_name'=>'Tim Demo','phone'=>'080000000001'],
            ['code'=>'DMY-SUP-02','name'=>'DEMO - Dairy & Fresh Supply','contact_name'=>'Tim Demo','phone'=>'080000000002'],
            ['code'=>'DMY-SUP-03','name'=>'DEMO - Packaging Partner','contact_name'=>'Tim Demo','phone'=>'080000000003'],
        ];
        foreach ($suppliers as $s) {
            DB::table('suppliers')->updateOrInsert(['code'=>$s['code']],$s+['id'=>DB::table('suppliers')->where('code',$s['code'])->value('id') ?? (string)Str::uuid(),'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
        }
        $items = [
            ['DMY-BEAN-001','Biji Kopi Arabika House Blend','Coffee', 'KG', 5, 18, 145000],
            ['DMY-BEAN-002','Biji Kopi Robusta','Coffee','KG',3,10,95000],
            ['DMY-MILK-001','Susu Fresh Milk','Dairy','L',10,40,19000],
            ['DMY-MILK-002','Susu Oat','Dairy','L',4,15,32000],
            ['DMY-SYR-001','Vanilla Syrup','Syrup','BTL',3,12,65000],
            ['DMY-SYR-002','Caramel Syrup','Syrup','BTL',3,12,65000],
            ['DMY-SUGAR-01','Gula Aren Cair','Sweetener','L',5,20,38000],
            ['DMY-CHOC-01','Cokelat Bubuk','Powder','KG',2,8,88000],
            ['DMY-CUP-001','Cup 12 oz','Packaging','PCS',200,1000,650],
            ['DMY-CUP-002','Cup 16 oz','Packaging','PCS',200,1000,750],
            ['DMY-LID-001','Tutup Cup','Packaging','PCS',200,1000,250],
            ['DMY-TISSUE-01','Tisu Napkin','Packaging','PCS',100,500,100],
        ];
        $central = DB::table('inventory_locations')->where('location_type','central_warehouse')->where('is_active',true)->first();
        foreach ($items as [$sku,$name,$category,$unit,$minimum,$qty,$cost]) {
            $unitId = $units[$unit] ?? $units['PCS'];
            $id = DB::table('ingredients')->where('sku',$sku)->value('id') ?? (string)Str::uuid();
            DB::table('ingredients')->updateOrInsert(['sku'=>$sku],['id'=>$id,'name'=>$name,'category'=>$category,'base_unit_id'=>$unitId,'reorder_level'=>$minimum,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
            if ($central && !DB::table('inventory_movements')->where('document_type','demo_opening')->where('document_id',$id)->exists()) {
                DB::table('stock_balances')->insertOrIgnore(['location_id'=>$central->id,'ingredient_id'=>$id,'quantity_on_hand'=>0,'average_unit_cost'=>0,'updated_at'=>$now]);
                DB::table('inventory_movements')->insert(['id'=>(string)Str::uuid(),'location_id'=>$central->id,'ingredient_id'=>$id,'movement_type'=>'opening_balance','quantity_delta'=>$qty,'unit_cost_base'=>$cost,'document_type'=>'demo_opening','document_id'=>$id,'event_key'=>'seed-v1','occurred_at'=>$now,'created_by'=>$user->id,'created_at'=>$now,'updated_at'=>$now]);
                DB::table('stock_balances')->where('location_id',$central->id)->where('ingredient_id',$id)->update(['quantity_on_hand'=>$qty,'average_unit_cost'=>$cost,'updated_at'=>$now]);
            }
        }
        return response()->json(['message'=>'Data demo berhasil disiapkan. SKU dan supplier demo memakai awalan DMY-.','ingredients'=>count($items),'suppliers'=>count($suppliers)]);
    }
}
