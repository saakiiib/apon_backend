<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\Pilot;
use App\Support\ServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Staging only: explicitly share ONE existing fictional health diary reading. */
class CareShareController extends Controller {
    private function consumer(Request $r): User {
        $u=Pilot::consumer($r);
        abort_unless(config('apon.share_pilot'),403,'Sharing pilot disabled.');
        return $u;
    }
    public function index(Request $r) {
        $u=$this->consumer($r);
        $rows=DB::table('care_shares as s')->join('care_entries as e','e.id','=','s.entry_id')
            ->whereColumn('s.owner_id','e.user_id')->where('e.kind','reading')
            ->where(fn($q)=>$q->where('s.owner_id',$u->id)->orWhere('s.recipient_id',$u->id))
            ->orderByDesc('s.id')->limit(100)->get(['s.id','s.owner_id','s.recipient_id','s.accepted_at','s.revoked_at','s.expires_at','s.invite_expires_at','s.entry_id']);
        return Pilot::json(['items'=>$rows->map(function($s)use($u){
            $owner=$s->owner_id==$u->id;
            $state=$s->revoked_at?'revoked':(now()->gte($s->expires_at)||(!$s->accepted_at&&now()->gte($s->invite_expires_at))?'expired':($s->accepted_at?'active':'pending'));
            return ['id'=>$s->id,'entry_id'=>$owner?$s->entry_id:null,'direction'=>$owner?'sent':'received','state'=>$state,'expires_at'=>$s->expires_at];
        })->all()]);
    }
    public function invite(Request $r) {
        $u=$this->consumer($r); $v=$r->validate(['entry_id'=>'required|integer|min:1','fictional'=>'required|accepted']);
        $code=bin2hex(random_bytes(16));
        $id=DB::transaction(function()use($u,$v,$code){
            $owner=User::whereKey($u->id)->lockForUpdate()->firstOrFail(); ServiceAccess::require('sharing',$owner);
            $entry=DB::table('care_entries')->where('id',$v['entry_id'])->where('user_id',$u->id)->where('kind','reading')->lockForUpdate()->first(); abort_unless($entry,404);
            abort_if(DB::table('care_shares')->where('owner_id',$u->id)->where('expires_at','>',now())->whereNull('revoked_at')->count()>=10,422,'Active sharing limit reached.');
            $id=DB::table('care_shares')->insertGetId(['owner_id'=>$u->id,'entry_id'=>$entry->id,'code_hash'=>hash('sha256',$code),'invite_expires_at'=>now()->addMinutes(15),'expires_at'=>now()->addHours(24),'created_at'=>now(),'updated_at'=>now()]);
            Pilot::audit($u,'share.invited','care_share',$id); return $id;
        });
        return Pilot::json(['id'=>$id,'code'=>$code,'invite_minutes'=>15,'access_hours'=>24],201);
    }
    public function accept(Request $r) {
        $u=$this->consumer($r); $v=$r->validate(['code'=>'required|string|size:32|regex:/^[a-fA-F0-9]+$/','fictional'=>'required|accepted']);
        $id=DB::transaction(function()use($u,$v){
            $s=DB::table('care_shares')->where('code_hash',hash('sha256',strtolower($v['code'])))->lockForUpdate()->first();
            abort_unless($s && !$s->accepted_at && !$s->revoked_at && now()->lt($s->invite_expires_at) && now()->lt($s->expires_at) && $s->owner_id!=$u->id,404,'Invitation unavailable.');
            $owner=User::find($s->owner_id); abort_unless($owner&&ServiceAccess::allows('sharing',$owner),404,'Invitation unavailable.');
            DB::table('care_shares')->where('id',$s->id)->update(['recipient_id'=>$u->id,'accepted_at'=>now(),'updated_at'=>now()]);
            Pilot::audit($u,'share.accepted','care_share',$s->id); return $s->id;
        }); return Pilot::json(['id'=>$id]);
    }
    public function reading(Request $r,int $id) {
        $u=$this->consumer($r);
        $row=DB::table('care_shares as s')->join('care_entries as e','e.id','=','s.entry_id')->whereColumn('s.owner_id','e.user_id')->where('s.id',$id)->where('s.recipient_id',$u->id)->whereNotNull('s.accepted_at')->whereNull('s.revoked_at')->where('s.expires_at','>',now())->where('e.kind','reading')->first(['e.payload','s.owner_id']);
        abort_unless($row,404); $owner=User::find($row->owner_id); abort_unless($owner&&ServiceAccess::allows('sharing',$owner),404);
        Pilot::audit($u,'share.viewed','care_share',$id);
        return Pilot::json(['data'=>json_decode(Crypt::decryptString($row->payload),true,512,JSON_THROW_ON_ERROR)]);
    }
    public function revoke(Request $r,int $id) {
        $u=$this->consumer($r);
        DB::transaction(function()use($u,$id){
            $s=DB::table('care_shares')->where('id',$id)->where(fn($q)=>$q->where('owner_id',$u->id)->orWhere('recipient_id',$u->id))->lockForUpdate()->first(); abort_unless($s,404);
            if(!$s->revoked_at){DB::table('care_shares')->where('id',$id)->update(['revoked_at'=>now(),'updated_at'=>now()]); Pilot::audit($u,'share.revoked','care_share',$id);}
        }); return response()->noContent();
    }
}
