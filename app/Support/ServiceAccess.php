<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class ServiceAccess {
    // Offline medication care is deliberately not remotely gated.
    public const CORE=['personal_reminders','dose_history','dose_corrections','local_export','stock_tracking','refill_alerts'];
    public const SERVICES=['catalogue'=>'free','pharmacy'=>'free','quotations'=>'free','documents'=>'premium','reading'=>'premium','appointment'=>'premium','profile'=>'premium','sharing'=>'premium'];
    public const LABELS=['catalogue'=>'Medicine catalogue','pharmacy'=>'Find a pharmacy','quotations'=>'Pharmacy quotations','documents'=>'Medical documents','reading'=>'Health records','appointment'=>'Appointments','profile'=>'Family profiles','sharing'=>'Care sharing'];
    public static function settings(): array {
        $keys=array_map(fn($k)=>'service_'.$k,array_keys(self::SERVICES));
        $values=DB::table('ops_settings')->whereIn('key',array_merge($keys,['intro_enabled','intro_days']))->pluck('value','key');
        $rules=[];foreach(self::SERVICES as $k=>$default){$value=$values['service_'.$k]??$default;$rules[$k]=in_array($value,['free','premium','disabled'],true)?$value:$default;}
        return ['services'=>$rules,'intro_enabled'=>($values['intro_enabled']??'0')==='1' && Pilot::enabled(),'intro_days'=>max(1,min(90,(int)($values['intro_days']??30)))];
    }
    public static function publicPolicy(): array {
        $policy=self::settings();
        if(!Pilot::enabled()) foreach($policy['services'] as $key=>$value) {if($key!=='catalogue') $policy['services'][$key]='disabled';}
        if(!config('apon.share_pilot')) $policy['services']['sharing']='disabled';
        return $policy;
    }
    public static function allows(string $key,?User $u=null): bool {
        $rule=self::settings()['services'][$key]??'disabled';
        return $rule==='free'||($rule==='premium'&&$u&&Pilot::premium($u));
    }
    public static function require(string $key,?User $u=null): void {abort_unless(self::allows($key,$u),403,'Service access required.');}
    public static function eligible(User $u,?array $settings=null): bool {
        $s=$settings??self::settings();
        return $s['intro_enabled']&&!$u->is_admin&&!$u->is_partner&&($u->email_verified_at!==null||$u->intro_approved)&&$u->intro_claimed_at===null&&!Pilot::premium($u);
    }
}
