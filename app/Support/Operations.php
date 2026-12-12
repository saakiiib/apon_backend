<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class Operations {
    public const SLOTS=['landing_intro'=>'Website introduction','support_notice'=>'Support announcement','app_notice'=>'App announcement (API only)'];
    public const DEFAULTS=['premium_monthly_bdt'=>'149','premium_annual_bdt'=>'1499','scenario_fee_bps'=>'200','ios_version'=>'1.5.0','android_version'=>'1.5.0'];
    public static function settings(): array {return array_replace(self::DEFAULTS,DB::table('ops_settings')->whereIn('key',array_keys(self::DEFAULTS))->pluck('value','key')->all());}
    public static function published(string $slot): ?string {return DB::table('ops_content')->where('slot',$slot)->value('published');}
    public static function check(): int {
        // A failed database cannot persist its own heartbeat. CLI exit failure and stale timestamp are the signals.
        $start=hrtime(true); DB::select('SELECT 1'); $ms=(int)min(4294967295,round((hrtime(true)-$start)/1000000));
        $failed=Schema::hasTable('failed_jobs')?DB::table('failed_jobs')->count():null;
        return DB::table('ops_health_checks')->insertGetId(['database_ok'=>true,'storage_writable'=>is_writable(storage_path('app')),'database_ms'=>$ms,'failed_jobs'=>$failed,'created_at'=>now()]);
    }
}
