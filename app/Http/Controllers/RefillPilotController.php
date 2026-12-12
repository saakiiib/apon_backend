<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
class RefillPilotController extends Controller {
    public function partners(Request $r) {Pilot::consumer($r); return Pilot::json(['items'=>DB::table('pharmacy_partners')->where('approved',true)->orderBy('name')->orderBy('id')->limit(100)->get(['id','name','area'])]);}
    public function index(Request $r) {$u=Pilot::consumer($r); $rows=DB::table('refill_requests')->where('user_id',$u->id)->orderByDesc('id')->limit(100)->get(); return Pilot::json(['items'=>$rows->map(fn($r)=>['id'=>$r->id,'partner_id'=>$r->pharmacy_partner_id,'description'=>Crypt::decryptString($r->request_cipher),'status'=>$r->status,'quote_paisa'=>$r->quote_paisa])->all()]);}
    public function create(Request $r) {
        $u=Pilot::consumer($r); $v=$r->validate(['partner_id'=>'required|integer','description'=>'required|string|max:300','fictional'=>'required|accepted']);
        $id=DB::transaction(function()use($u,$v){
            \App\Models\User::whereKey($u->id)->lockForUpdate()->firstOrFail(); abort_if(DB::table('refill_requests')->where('user_id',$u->id)->count()>=100,422);
            $p=DB::table('pharmacy_partners')->where('id',$v['partner_id'])->lockForUpdate()->first(); abort_unless($p && $p->approved,422);
            $id=DB::table('refill_requests')->insertGetId(['user_id'=>$u->id,'pharmacy_partner_id'=>$p->id,'request_cipher'=>Crypt::encryptString($v['description']),'status'=>'submitted','created_at'=>now(),'updated_at'=>now()]); Pilot::audit($u,'refill.submitted','refill',$id); return $id;
        }); return Pilot::json(['id'=>$id,'status'=>'submitted'],201);
    }
    public function action(Request $r,int $id) {
        $u=Pilot::consumer($r); $action=$r->validate(['action'=>'required|in:confirm,cancel','expected_quote_paisa'=>'exclude_unless:action,confirm|required|integer|min:1'])['action'];
        DB::transaction(function()use($u,$id,$action,$r){
            $row=DB::table('refill_requests')->where('id',$id)->where('user_id',$u->id)->lockForUpdate()->first(); abort_unless($row,404);
            if($action==='confirm'){abort_unless($row->status==='quoted' && (int)$row->quote_paisa===(int)$r->expected_quote_paisa && DB::table('pharmacy_partners')->where('id',$row->pharmacy_partner_id)->where('approved',true)->exists(),409); $next='confirmed';}
            else {abort_unless(in_array($row->status,['submitted','reviewed','quoted','confirmed'],true),409); $next='cancelled';}
            DB::table('refill_requests')->where('id',$id)->update(['status'=>$next,'updated_at'=>now()]); Pilot::audit($u,'refill.'.$next,'refill',$id);
        }); return response()->noContent();
    }
}
