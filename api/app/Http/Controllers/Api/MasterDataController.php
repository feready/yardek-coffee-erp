<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MasterDataController extends Controller
{
    public function outlets() {
        return response()->json(['data'=>DB::table('outlets')->orderBy('code')->get()]);
    }

    public function createOutlet(Request $request) {
        $data=$request->validate(['code'=>'required|string|max:30|unique:outlets,code','name'=>'required|string|max:120','address'=>'nullable|string|max:2000']);
        $id=(string)Str::uuid();
        DB::transaction(function() use($data,$id) {
            DB::table('outlets')->insert(['id'=>$id,'code'=>strtoupper($data['code']),'name'=>$data['name'],'address'=>$data['address']??null,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('inventory_locations')->insert(['id'=>(string)Str::uuid(),'code'=>'OUT-'.$data['code'],'name'=>$data['name'].' - Stock','location_type'=>'outlet','outlet_id'=>$id,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Outlet dan lokasi stok berhasil dibuat.','id'=>$id],201);
    }

    public function units() {
        return response()->json(['data'=>DB::table('units')->where('is_active',true)->orderBy('dimension')->orderBy('code')->get()]);
    }

    public function ingredients() {
        $rows=DB::table('ingredients as i')->join('units as u','u.id','=','i.base_unit_id')->select('i.*','u.code as base_unit')->where('i.is_active',true)->orderBy('i.name')->get();
        return response()->json(['data'=>$rows]);
    }

    public function createIngredient(Request $request) {
        $data=$request->validate(['sku'=>'required|string|max:40|unique:ingredients,sku','name'=>'required|string|max:160','category'=>'nullable|string|max:80','base_unit_id'=>'required|uuid|exists:units,id','reorder_level'=>'nullable|numeric|min:0']);
        $id=(string)Str::uuid();
        DB::table('ingredients')->insert(['id'=>$id,'sku'=>strtoupper($data['sku']),'name'=>$data['name'],'category'=>$data['category']??null,'base_unit_id'=>$data['base_unit_id'],'reorder_level'=>$data['reorder_level']??0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['message'=>'Bahan baku berhasil dibuat.','id'=>$id],201);
    }

    public function suppliers() {
        return response()->json(['data'=>DB::table('suppliers')->where('is_active',true)->orderBy('name')->get()]);
    }

    public function createSupplier(Request $request) {
        $data=$request->validate(['code'=>'required|string|max:30|unique:suppliers,code','name'=>'required|string|max:160','contact_name'=>'nullable|string|max:120','phone'=>'nullable|string|max:40','email'=>'nullable|email|max:160','address'=>'nullable|string|max:2000']);
        $id=(string)Str::uuid();
        DB::table('suppliers')->insert(['id'=>$id,'code'=>strtoupper($data['code']),'name'=>$data['name'],'contact_name'=>$data['contact_name']??null,'phone'=>$data['phone']??null,'email'=>$data['email']??null,'address'=>$data['address']??null,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['message'=>'Supplier berhasil dibuat.','id'=>$id],201);
    }
}
