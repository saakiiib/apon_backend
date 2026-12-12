<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\Pilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class PlatformController extends Controller {
    public function appInfo() {
        $settings=\App\Support\Operations::settings();
        return response()->json(['brand'=>'HealthOS','ios_version'=>$settings['ios_version'],'android_version'=>$settings['android_version'],'announcement'=>\App\Support\Operations::published('app_notice'),'force_update'=>false,'staging_only'=>true])->header('Cache-Control','no-store');
    }
    public function plans() { return response()->json([
        'plans'=>config('apon.plans'), 'premium_checkout_enabled'=>false, 'pharmacy_orders_enabled'=>false,
        'staging_signup'=> app()->environment(['local','staging','testing']) && (bool) config('apon.staging_signup'), 'release'=>'V6-RC1', 'prices_provisional'=>true, 'care_pilot_enabled'=>Pilot::enabled(),'share_pilot_enabled'=>Pilot::enabled() && (bool)config('apon.share_pilot'),
    ]); }
    public function status() {
        return response()->json(['release'=>'V6-RC1','api_version'=>1,'environment'=>'staging','medical_sync_enabled'=>false,'care_pilot_enabled'=>Pilot::enabled(),'share_pilot_enabled'=>Pilot::enabled() && (bool)config('apon.share_pilot'),'premium_checkout_enabled'=>false,'pharmacy_orders_enabled'=>false])->header('Cache-Control','no-store');
    }
    private function account(User $user): array { return ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'plan'=>Pilot::premium($user)?'premium':'basic','premium_active'=>Pilot::premium($user)]; }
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
    public function logout(Request $r) { $this->mobile($r); $token=$r->user()->currentAccessToken(); abort_unless($token instanceof \Laravel\Sanctum\PersonalAccessToken,403); $token->delete(); return response()->noContent(); }
    public function deleteAccount(Request $r) {
        $this->mobile($r);
        $r->validate(['password'=>'required|string|max:128']);
        if (strlen($r->password) > 72 || !Hash::check($r->password,$r->user()->password)) throw ValidationException::withMessages(['password'=>['Invalid credentials.']]);
        DB::transaction(function() use ($r) { $r->user()->tokens()->delete(); $r->user()->delete(); });
        return response()->noContent();
    }
    public function catalogue(Request $r) {
        $v=$r->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1|max:10000']);
        $q=trim($v['q']??'');
        $rows=DB::table('medicine_catalogue')->whereNotNull('verified_at')->whereNotNull('verified_by');
        if ($q!=='') $rows->where(function($b) use($q){ $b->where('name','like','%'.$q.'%')->orWhere('generic_name','like','%'.$q.'%'); });
        return response()->json($rows->orderBy('name')->orderBy('id')->paginate(25,['id','name','generic_name','strength','manufacturer']));
    }
}
