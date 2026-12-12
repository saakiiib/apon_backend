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
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',false)->lockForUpdate()->firstOrFail(); $u->premium_until=(int)$v['days']?now()->addDays((int)$v['days']):null; $u->save(); Pilot::audit($r->user(),'premium.staging_grant','account',$u->id);}); return back()->with('status','Test entitlement updated. No payment taken.');
    }
    public function partner(Request $r) {
        $this->guard($r); $v=$r->validate(['email'=>'required|email|max:254','name'=>'required|string|max:120','area'=>'required|string|max:120','district'=>'nullable|string|max:80','public_address'=>'nullable|string|max:240','licence_reference'=>'required|string|max:120']);
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',true)->lockForUpdate()->firstOrFail(); abort_if(DB::table('pharmacy_partners')->where('operator_id',$u->id)->exists(),422); $id=DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$u->id,'name'=>$v['name'],'area'=>trim($v['area']),'district'=>isset($v['district'])?trim($v['district']):null,'public_address'=>isset($v['public_address'])?trim($v['public_address']):null,'licence_reference'=>$v['licence_reference'],'created_at'=>now(),'updated_at'=>now()]); Pilot::audit($r->user(),'partner.created','partner',$id);}); return back()->with('status','Draft test partner created.');
    }
    public function location(Request $r, int $id) {
        $this->guard($r);
        $v = $r->validate(['district'=>'required|string|max:80','area'=>'required|string|max:120','public_address'=>'nullable|string|max:240']);
        DB::transaction(function() use ($r,$v,$id) {
            $p=DB::table('pharmacy_partners')->where('id',$id)->lockForUpdate()->first(); abort_unless($p,404);
            DB::table('pharmacy_partners')->where('id',$id)->update([
                'district'=>trim($v['district']), 'area'=>trim($v['area']),
                'public_address'=>isset($v['public_address'])?trim($v['public_address']):null,
                'updated_at'=>now(),
            ]);
            Pilot::audit($r->user(),'partner.location_updated','partner',$id);
        });
        return back()->with('status','Test pharmacy location updated.');
    }
    public function approval(Request $r,int $id) {
        $this->guard($r); $v=$r->validate(['action'=>'required|in:approve,suspend','confirmation'=>'exclude_unless:action,approve|required|accepted']); DB::transaction(function()use($r,$id,$v){$p=DB::table('pharmacy_partners')->where('id',$id)->lockForUpdate()->first(); abort_unless($p,404); DB::table('pharmacy_partners')->where('id',$id)->update(['approved'=>$v['action']==='approve','updated_at'=>now()]); Pilot::audit($r->user(),'partner.'.$v['action'],'partner',$id);}); return back()->with('status','Test partner updated.');
    }
}
