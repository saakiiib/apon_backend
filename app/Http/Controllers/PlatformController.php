<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\Pilot;
use App\Support\ServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class PlatformController extends Controller {
    public function appInfo() {
        $settings=\App\Support\Operations::settings();
        return response()->json(['brand'=>'HealthOS','ios_version'=>$settings['ios_version'],'android_version'=>$settings['android_version'],'announcement'=>\App\Support\Operations::published('app_notice'),'force_update'=>false,'staging_only'=>true])->header('Cache-Control','no-store');
    }
    public static function currentPlans(): array {
        $settings=\App\Support\Operations::settings();
        $policy=ServiceAccess::publicPolicy()['services'];
        $basic=array_merge(ServiceAccess::CORE,array_keys(array_filter($policy,fn($v)=>$v==='free')));
        $premium=array_keys(array_filter($policy,fn($v)=>$v==='premium'));
        return [['id'=>'basic','name'=>'Basic','monthly_bdt'=>0,'annual_bdt'=>0,'features'=>$basic],['id'=>'premium','name'=>'Premium','monthly_bdt'=>(int)$settings['premium_monthly_bdt'],'annual_bdt'=>(int)$settings['premium_annual_bdt'],'features'=>array_merge(['basic'],$premium)]];
    }
    public function plans() { return response()->json([
        'plans'=>self::currentPlans(), 'service_policy'=>ServiceAccess::publicPolicy(), 'premium_checkout_enabled'=>false, 'pharmacy_orders_enabled'=>false,
        'staging_signup'=> app()->environment(['local','staging','testing']) && (bool) config('apon.staging_signup'), 'release'=>'V12', 'prices_provisional'=>true, 'care_pilot_enabled'=>Pilot::enabled(),'share_pilot_enabled'=>Pilot::enabled() && (bool)config('apon.share_pilot'),
    ])->header('Cache-Control','no-store'); }
    public function status() {
        return response()->json(['release'=>'V12','api_version'=>1,'environment'=>'staging','medical_sync_enabled'=>false,'care_pilot_enabled'=>Pilot::enabled(),'share_pilot_enabled'=>Pilot::enabled() && (bool)config('apon.share_pilot'),'premium_checkout_enabled'=>false,'pharmacy_orders_enabled'=>false])->header('Cache-Control','no-store');
    }
    private function account(User $user): array { return ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'plan'=>Pilot::premium($user)?'premium':'basic','premium_active'=>Pilot::premium($user),'premium_until'=>$user->premium_until?->toIso8601String(),'profile'=>$user->care_profile_cipher ? json_decode(Crypt::decryptString($user->care_profile_cipher),true,512,JSON_THROW_ON_ERROR) : (object)[],'email_verified'=>$user->email_verified_at!==null,'intro_eligible'=>ServiceAccess::eligible($user),'intro_claimed'=>$user->intro_claimed_at!==null]; }
    public function register(Request $r) {
        abort_unless(app()->environment(['local','staging','testing']) && config('apon.staging_signup'),403);
        $email=$r->input('email'); if (is_string($email)) $r->merge(['email'=>strtolower(trim($email))]);
        $v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:254|unique:users,email','password'=>['required','string','max:128',Password::min(12), function($attribute,$value,$fail){ if (strlen($value)>72) $fail('Password must not exceed 72 bytes.'); }]]);
        $u=User::create($v);
        return response()->json(['account'=>$this->account($u),'token'=>$u->createToken('mobile',['mobile'],now()->addHours(12))->plainTextToken],201)->header('Cache-Control','no-store, private');
    }
    public function login(Request $r) {
        $v=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:128']);
        $u=User::where('email',strtolower(trim($v['email'])))->first();
        // Admin accounts never authenticate through the mobile API.
        if (!$u || $u->is_admin || $u->is_partner || strlen($v['password']) > 72 || !Hash::check($v['password'],$u->password)) throw ValidationException::withMessages(['email'=>['Invalid credentials.']]);
        return response()->json(['account'=>$this->account($u),'token'=>$u->createToken('mobile',['mobile'],now()->addHours(12))->plainTextToken])->header('Cache-Control','no-store, private');
    }
    private function mobile(Request $r): void {
        abort_unless(!$r->user()->is_admin && !$r->user()->is_partner && $r->user()->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken && $r->user()->tokenCan('mobile'),403);
    }
    public function me(Request $r) { $this->mobile($r); return response()->json(['account'=>$this->account($r->user())])->header('Cache-Control','no-store'); }
    public function updateProfile(Request $r) {
        $u=Pilot::consumer($r); $v=$r->validate(['name'=>'required|string|max:100','district'=>'nullable|string|max:80','area'=>'nullable|string|max:120','mobile'=>'nullable|string|max:40','fictional'=>'required|accepted']);
        DB::transaction(function()use($u,$v){$locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail();$locked->name=$v['name'];$locked->care_profile_cipher=Crypt::encryptString(json_encode(array_intersect_key($v,array_flip(['district','area','mobile'])),JSON_THROW_ON_ERROR));$locked->save();Pilot::audit($u,'account.profile_updated','account',$u->id);});
        return Pilot::json(['account'=>$this->account($u->fresh())]);
    }
    public function logout(Request $r) { $this->mobile($r); $token=$r->user()->currentAccessToken(); abort_unless($token instanceof \Laravel\Sanctum\PersonalAccessToken,403); $token->delete(); return response()->noContent(); }
    public function deleteAccount(Request $r) {
        $this->mobile($r);
        $r->validate(['password'=>'required|string|max:128']);
        if (strlen($r->password) > 72 || !Hash::check($r->password,$r->user()->password)) throw ValidationException::withMessages(['password'=>['Invalid credentials.']]);
        DB::transaction(function() use ($r) { $r->user()->tokens()->delete(); $r->user()->delete(); });
        return response()->noContent();
    }
    private function catalogueAccess(Request $r): void {
        if(ServiceAccess::allows('catalogue')) return;
        $u=$r->user('sanctum'); abort_unless($u && !$u->is_admin && !$u->is_partner && $u->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken && $u->tokenCan('mobile'),403);
        ServiceAccess::require('catalogue',$u);
    }
    public function catalogueDetail(Request $r,int $id) {
        $this->catalogueAccess($r);
        $row=DB::table('medicine_catalogue')->where('id',$id)->whereNotNull('verified_at')->whereNotNull('verified_by')->first(['id','name','generic_name','strength','manufacturer']);
        abort_unless($row,404); return response()->json(['item'=>$row])->header('Cache-Control','no-store');
    }
    public function catalogue(Request $r) {
        $this->catalogueAccess($r);
        $v=$r->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1|max:10000']);
        $q=trim($v['q']??'');
        $rows=DB::table('medicine_catalogue')->whereNotNull('verified_at')->whereNotNull('verified_by');
        if ($q!=='') { $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($q)).'%'; $rows->where(function($b) use($pattern){ $b->whereRaw("LOWER(name) LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("LOWER(generic_name) LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("LOWER(manufacturer) LIKE ? ESCAPE '!'",[$pattern]); }); }
        return response()->json($rows->orderBy('name')->orderBy('id')->paginate(25,['id','name','generic_name','strength','manufacturer']));
    }
}
