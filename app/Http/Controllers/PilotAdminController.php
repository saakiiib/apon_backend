<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PilotAdminController extends Controller {
    private function guard(Request $r): void {Pilot::guard(); abort_unless($r->user()?->is_admin,403);}
    public function index(Request $r) {
        $this->guard($r); return response()->view('pilot-admin',['partners'=>DB::table('pharmacy_partners')->orderByDesc('id')->paginate(25),'premiumCount'=>User::where('premium_until','>',now())->where('is_admin',false)->where('is_partner',false)->count(),'requestCounts'=>DB::table('refill_requests')->select('status',DB::raw('count(*) as total'))->groupBy('status')->get()])->header('Cache-Control','no-store');
    }
    public function grant(Request $r) {
        $this->guard($r); $v=$r->validate(['email'=>'required|email|max:254','days'=>'required|integer|min:0|max:30']);
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',false)->lockForUpdate()->firstOrFail(); $u->premium_until=$v['days']?now()->addDays($v['days']):null; $u->save(); Pilot::audit($r->user(),'premium.staging_grant','account',$u->id);}); return back()->with('status','Test entitlement updated. No payment taken.');
    }
    public function partner(Request $r) {
        $this->guard($r); $v=$r->validate(['email'=>'required|email|max:254','name'=>'required|string|max:120','area'=>'required|string|max:120','licence_reference'=>'required|string|max:120']);
        DB::transaction(function()use($r,$v){$u=User::where('email',strtolower(trim($v['email'])))->where('is_admin',false)->where('is_partner',true)->lockForUpdate()->firstOrFail(); abort_if(DB::table('pharmacy_partners')->where('operator_id',$u->id)->exists(),422); $id=DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$u->id,'name'=>$v['name'],'area'=>$v['area'],'licence_reference'=>$v['licence_reference'],'created_at'=>now(),'updated_at'=>now()]); Pilot::audit($r->user(),'partner.created','partner',$id);}); return back()->with('status','Draft test partner created.');
    }
    public function approval(Request $r,int $id) {
        $this->guard($r); $v=$r->validate(['action'=>'required|in:approve,suspend','confirmation'=>'exclude_unless:action,approve|required|accepted']); DB::transaction(function()use($r,$id,$v){$p=DB::table('pharmacy_partners')->where('id',$id)->lockForUpdate()->first(); abort_unless($p,404); DB::table('pharmacy_partners')->where('id',$id)->update(['approved'=>$v['action']==='approve','updated_at'=>now()]); Pilot::audit($r->user(),'partner.'.$v['action'],'partner',$id);}); return back()->with('status','Test partner updated.');
    }
}
