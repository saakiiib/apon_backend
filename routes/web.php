<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController as A;
use App\Http\Controllers\PilotAdminController as PA;
use App\Http\Controllers\PartnerController as P;
Route::get('/',fn()=>view('landing'));
Route::view('/privacy','privacy');
Route::view('/support','support');
Route::get('/admin/login',[A::class,'loginPage'])->name('login');
Route::post('/admin/login',[A::class,'login'])->middleware('throttle:admin-login');
Route::middleware('auth')->prefix('admin')->group(function(){
    Route::get('/',[A::class,'dashboard']);
    Route::post('/catalogue',[A::class,'create']);
    Route::post('/catalogue/{id}/review',[A::class,'review'])->whereNumber('id');
    Route::post('/logout',[A::class,'logout']);
});

Route::middleware('auth')->prefix('admin/pilot')->group(function(){
    Route::get('/',[PA::class,'index']);
    Route::post('/grant',[PA::class,'grant'])->middleware('throttle:pilot-grant');
    Route::post('/partners',[PA::class,'partner']);
    Route::post('/partners/{id}',[PA::class,'approval'])->whereNumber('id');
});
Route::get('/partner/login',[P::class,'loginPage']);
Route::post('/partner/login',[P::class,'login'])->middleware('throttle:partner-login');
Route::middleware('auth')->prefix('partner')->group(function(){
    Route::get('/',[P::class,'index']);
    Route::post('/requests/{id}',[P::class,'action'])->whereNumber('id');
    Route::post('/logout',[P::class,'logout']);
});
