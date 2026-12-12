<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PlatformController as P;
use App\Http\Controllers\CarePilotController as C;
use App\Http\Controllers\RefillPilotController as R;
use App\Http\Controllers\CareShareController as S;
Route::prefix('v1')->group(function(){
    Route::get('/status',[P::class,'status'])->middleware('throttle:api-public');
    Route::get('/app-info',[P::class,'appInfo'])->middleware('throttle:api-public');
    Route::get('/plans',[P::class,'plans'])->middleware('throttle:api-public');
    Route::get('/catalogue',[P::class,'catalogue'])->middleware('throttle:api-public');
    Route::post('/auth/register',[P::class,'register'])->middleware('throttle:auth-register');
    Route::post('/auth/login',[P::class,'login'])->middleware('throttle:auth-login');
    Route::middleware(['auth:sanctum','throttle:api-authenticated'])->group(function(){
        Route::get('/care/entries',[C::class,'index']);
        Route::post('/care/entries',[C::class,'create']);
        Route::patch('/care/entries/{id}',[C::class,'updateEntry'])->whereNumber('id');
        Route::delete('/care/entries/{id}',[C::class,'delete'])->whereNumber('id');
        Route::get('/care/documents',[C::class,'documents']);
        Route::post('/care/documents',[C::class,'upload'])->middleware('throttle:care-documents-write');
        Route::get('/care/documents/{id}',[C::class,'download'])->whereNumber('id')->middleware('throttle:care-documents-read');
        Route::patch('/care/documents/{id}',[C::class,'updateDocument'])->whereNumber('id')->middleware('throttle:care-documents-write');
        Route::delete('/care/documents/{id}',[C::class,'removeDocument'])->whereNumber('id');
        Route::get('/pharmacy/partners',[R::class,'partners']);
        Route::get('/pharmacy/locations',[R::class,'locations']);
        Route::get('/pharmacy/requests',[R::class,'index']);
        Route::post('/pharmacy/requests',[R::class,'create'])->middleware('throttle:pharmacy-requests-write');
        Route::post('/pharmacy/requests/{id}/action',[R::class,'action'])->whereNumber('id');
        Route::get('/care/shares',[S::class,'index']);
        Route::post('/care/shares',[S::class,'invite'])->middleware('throttle:care-shares-write');
        Route::post('/care/shares/accept',[S::class,'accept'])->middleware('throttle:care-shares-write');
        Route::get('/care/shares/{id}',[S::class,'reading'])->whereNumber('id');
        Route::delete('/care/shares/{id}',[S::class,'revoke'])->whereNumber('id');
        Route::get('/me',[P::class,'me']);
        Route::patch('/me',[P::class,'updateProfile']);
        Route::post('/auth/logout',[P::class,'logout']);
        Route::delete('/me',[P::class,'deleteAccount'])->middleware('throttle:account-delete');
    });
});
