<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PilotAdminController extends Controller {
    private function guard(Request $r): void {Pilot::guard(); abort_unless($r->user()?->is_admin && !$r->user()->is_partner,403);}
    public function index(Request $r) {
        $this->guard($r); return redirect('/admin/subscriptions')->header('Cache-Control','no-store');
    }
    public function grant(Request $r) {
        $this->guard($r); $v=$r->validate(['email'=>'required|email|max:254','days'=>'required|integer|min:0|max:30']);
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',false)->lockForUpdate()->firstOrFail(); $before=$u->premium_until; $u->premium_until=(int)$v['days']?now()->addDays((int)$v['days']):null; $u->save(); DB::table('membership_changes')->insert(['user_id'=>$u->id,'actor_id'=>$r->user()->id,'action'=>$v['days']?'grant':'revoke','previous_until'=>$before,'new_until'=>$u->premium_until,'reason'=>'Legacy test grant','created_at'=>now(),'updated_at'=>now()]); Pilot::audit($r->user(),'premium.staging_grant','account',$u->id);}); return back()->with('status','Test entitlement updated. No payment taken.');
    }
    public function membership(Request $r,int $id) {
        $this->guard($r);
        $v=$r->validate(['action'=>'required|in:grant,extend,revoke','expiry'=>'required_if:action,grant|nullable|date_format:Y-m-d|after_or_equal:today|before_or_equal:'.now()->addYear()->toDateString(),'days'=>'required_if:action,extend|nullable|integer|min:1|max:365','reason'=>'required|string|max:200','confirmation'=>'required|accepted']);
        DB::transaction(function()use($r,$v,$id){
            $u=User::whereKey($id)->where('is_admin',false)->where('is_partner',false)->lockForUpdate()->firstOrFail();
            $before=$u->premium_until;
            $until=match($v['action']){'grant'=>\Illuminate\Support\Carbon::parse($v['expiry'])->endOfDay(),'extend'=>($before && $before->isFuture()?$before->copy():now())->addDays((int)$v['days']),'revoke'=>null};
            abort_if($until && $until->gt(now()->addYear()->endOfDay()),422,'Test membership cannot exceed one year.');
            $u->premium_until=$until; $u->save();
            DB::table('membership_changes')->insert(['user_id'=>$u->id,'actor_id'=>$r->user()->id,'action'=>$v['action'],'previous_until'=>$before,'new_until'=>$until,'reason'=>$v['reason'],'created_at'=>now(),'updated_at'=>now()]);
            Pilot::audit($r->user(),'premium.'.$v['action'],'account',$u->id);
        }); return redirect('/admin/accounts/'.$id.'/membership')->with('status','Test membership updated. No payment collected.');
    }
    public function membershipPage(Request $r,int $id) {
        $this->guard($r); $account=User::whereKey($id)->where('is_admin',false)->where('is_partner',false)->firstOrFail();
        $history=DB::table('membership_changes')->where('user_id',$id)->orderByDesc('id')->paginate(20);
        return view('admin.membership',compact('account','history')+['section'=>'accounts']);
    }
    public function partner(Request $r) {
        $this->guard($r); $v=$r->validate(['email'=>'required|email|max:254','name'=>'required|string|max:120','area'=>'required|string|max:120','district'=>'nullable|string|max:80','public_address'=>'nullable|string|max:240','licence_reference'=>'required|string|max:120']);
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',true)->lockForUpdate()->firstOrFail(); abort_if(DB::table('pharmacy_partners')->where('operator_id',$u->id)->exists(),422); $id=DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$u->id,'name'=>$v['name'],'area'=>trim($v['area']),'district'=>isset($v['district'])?trim($v['district']):null,'public_address'=>isset($v['public_address'])?trim($v['public_address']):null,'licence_reference'=>$v['licence_reference'],'created_at'=>now(),'updated_at'=>now()]); Pilot::audit($r->user(),'partner.created','partner',$id);}); return back()->with('status','Draft test partner created.');
    }
    public function location(Request $r, int $id) {
        $this->guard($r);
        $v = $r->validate(['district'=>'required|string|max:80','area'=>'required|string|max:120','public_address'=>'nullable|string|max:240','latitude'=>'nullable|required_with:longitude|numeric|between:-90,90','longitude'=>'nullable|required_with:latitude|numeric|between:-180,180','phone'=>'nullable|string|max:40','opening_hours'=>'nullable|string|max:160']);
        DB::transaction(function() use ($r,$v,$id) {
            $p=DB::table('pharmacy_partners')->where('id',$id)->lockForUpdate()->first(); abort_unless($p,404);
            DB::table('pharmacy_partners')->where('id',$id)->update([
                'district'=>trim($v['district']), 'area'=>trim($v['area']),
                'public_address'=>isset($v['public_address'])?trim($v['public_address']):null,
                'updated_at'=>now(),
            ]+array_intersect_key($v,array_flip(['latitude','longitude','phone','opening_hours'])));
            Pilot::audit($r->user(),'partner.location_updated','partner',$id);
        });
        return back()->with('status','Test pharmacy location updated.');
    }
    public function approval(Request $r,int $id) {
        $this->guard($r); $v=$r->validate(['action'=>'required|in:approve,suspend','confirmation'=>'exclude_unless:action,approve|required|accepted']); DB::transaction(function()use($r,$id,$v){$p=DB::table('pharmacy_partners')->where('id',$id)->lockForUpdate()->first(); abort_unless($p,404); DB::table('pharmacy_partners')->where('id',$id)->update(['approved'=>$v['action']==='approve','updated_at'=>now()]); Pilot::audit($r->user(),'partner.'.$v['action'],'partner',$id);}); return back()->with('status','Test partner updated.');
    }
}
