<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class Pilot {
    public static function enabled(): bool {return app()->environment(['local','staging','testing']) && (bool)config('apon.care_pilot');}
    public static function guard(): void {abort_unless(self::enabled(),403,'Fictional-data staging pilot is disabled.');}
    public static function premium(User $u): bool {return self::enabled() && !$u->is_admin && !$u->is_partner && $u->premium_until?->isFuture() === true;}
    public static function consumer(Request $r): User {
        self::guard(); abort_unless($r->expectsJson(),406); $u=$r->user(); abort_unless($u && !$u->is_admin && !$u->is_partner && $u->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken && $u->tokenCan('mobile'),403); return $u;
    }
    public static function audit(User $u,string $action,string $type,int $id): void {DB::table('platform_audit_events')->insert(['actor_id'=>$u->id,'action'=>$action,'subject_type'=>$type,'subject_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);}
    public static function json(array $data,int $status=200) {return response()->json($data,$status)->header('Cache-Control','no-store, private');}
}
