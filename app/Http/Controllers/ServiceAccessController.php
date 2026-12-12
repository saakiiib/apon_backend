<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\Pilot;
use App\Support\ServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ServiceAccessController extends Controller {
    public function page(){return view('admin.services',['section'=>'services','settings'=>ServiceAccess::settings(),'labels'=>ServiceAccess::LABELS]);}
    public function save(Request $r){
        Pilot::guard();$rules=['services'=>'required|array:'.implode(',',array_keys(ServiceAccess::SERVICES)),'intro_enabled'=>'required|boolean','intro_days'=>'required|integer|min:1|max:90','confirmation'=>'required|accepted'];
        foreach(ServiceAccess::SERVICES as $key=>$_)$rules['services.'.$key]='required|in:free,premium,disabled';
        $v=$r->validate($rules);$values=['intro_enabled'=>(string)(int)$v['intro_enabled'],'intro_days'=>(string)$v['intro_days']];foreach($v['services'] as $k=>$val)$values['service_'.$k]=$val;
        DB::transaction(function()use($r,$values){foreach($values as $key=>$value){DB::table('ops_settings')->insertOrIgnore(['key'=>$key,'value'=>$value,'created_at'=>now(),'updated_at'=>now()]);$row=DB::table('ops_settings')->where('key',$key)->lockForUpdate()->first();DB::table('ops_settings')->where('id',$row->id)->update(['value'=>$value,'updated_at'=>now()]);Pilot::audit($r->user(),'service_policy.updated','setting',$row->id);}});
        return back()->with('status','Service access settings saved. Existing records and offline reminders are retained.');
    }
    public function approve(Request $r,int $id){
        Pilot::guard();$v=$r->validate(['approved'=>'required|boolean','confirmation'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$v){$u=User::whereKey($id)->where('is_admin',false)->where('is_partner',false)->lockForUpdate()->firstOrFail();$u->intro_approved=$v['approved'];$u->save();Pilot::audit($r->user(),'intro.approval_changed','account',$id);});return back()->with('status','Tester eligibility updated. Previous claims are retained.');
    }
    public function claim(Request $r){
        $u=Pilot::consumer($r);$r->validate(['confirmation'=>'required|accepted']);
        $until=DB::transaction(function()use($u){$locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail();$settings=ServiceAccess::settings();abort_unless(ServiceAccess::eligible($locked,$settings),409,'Introductory access is not available for this account.');$before=$locked->premium_until;$locked->intro_claimed_at=now();$locked->premium_until=now()->addDays($settings['intro_days']);$locked->save();DB::table('membership_changes')->insert(['user_id'=>$locked->id,'actor_id'=>$locked->id,'action'=>'intro_claim','previous_until'=>$before,'new_until'=>$locked->premium_until,'reason'=>'One-time complimentary access; no payment','created_at'=>now(),'updated_at'=>now()]);Pilot::audit($locked,'premium.intro_claimed','account',$locked->id);return $locked->premium_until;});
        return Pilot::json(['premium_until'=>$until->toIso8601String(),'premium_active'=>true],201);
    }
}
