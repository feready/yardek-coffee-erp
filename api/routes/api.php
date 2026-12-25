<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\DemoDataController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['ok'=>true,'service'=>'yardek-coffee-erp-api']));
Route::post('/auth/login',[AuthController::class,'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/demo/seed',[DemoDataController::class,'seed'])->middleware('role:owner');
    Route::post('/auth/logout',[AuthController::class,'logout']);
    Route::get('/auth/me',[AuthController::class,'me']);

    Route::middleware('role:owner,head_office,inventory_manager')->group(function () {
        Route::get('/outlets',[MasterDataController::class,'outlets']);
        Route::post('/outlets',[MasterDataController::class,'createOutlet']);
        Route::get('/units',[MasterDataController::class,'units']);
        Route::get('/ingredients',[MasterDataController::class,'ingredients']);
        Route::post('/ingredients',[MasterDataController::class,'createIngredient']);
        Route::get('/suppliers',[MasterDataController::class,'suppliers']);
        Route::post('/suppliers',[MasterDataController::class,'createSupplier']);
    });

    Route::prefix('inventory')->group(function () {
        Route::get('/locations',[InventoryController::class,'locations']);
        Route::get('/balances',[InventoryController::class,'balances']);
        Route::get('/movements',[InventoryController::class,'movements']);
        Route::post('/transfers',[InventoryController::class,'createTransfer'])->middleware('role:owner,head_office,inventory_manager,store_manager');
        Route::post('/transfers/{id}/approve',[InventoryController::class,'approveTransfer'])->middleware('role:owner,head_office,inventory_manager');
        Route::post('/transfers/{id}/dispatch',[InventoryController::class,'dispatchTransfer'])->middleware('role:owner,head_office,inventory_manager');
        Route::post('/transfers/{id}/receive',[InventoryController::class,'receiveTransfer']);
        Route::post('/receipts',[InventoryController::class,'createReceipt'])->middleware('role:owner,head_office,inventory_manager');
        Route::post('/receipts/{id}/post',[InventoryController::class,'postReceipt'])->middleware('role:owner,head_office,inventory_manager');
        Route::post('/counts',[InventoryController::class,'createCount'])->middleware('role:owner,head_office,inventory_manager,store_manager');
        Route::post('/counts/{id}/post',[InventoryController::class,'postCount'])->middleware('role:owner,head_office,inventory_manager,store_manager');
    });
});
