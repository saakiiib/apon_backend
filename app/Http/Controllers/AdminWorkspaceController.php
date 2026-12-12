<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Pilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminWorkspaceController extends Controller
{
    private function consumers() { return User::query()->where('is_admin',false)->where('is_partner',false); }
    private function page(string $name, array $data = []) { return response()->view('admin.workspace', ['section'=>$name]+$data)->header('Cache-Control','private, no-store'); }
    private function guard(Request $r): void { abort_unless($r->user()?->is_admin && !$r->user()->is_partner,403); }
    public function dashboard(Request $r) {
        $this->guard($r);
        $accounts=$this->consumers()->count();
        $premium=Pilot::enabled()?$this->consumers()->where('premium_until','>',now())->count():0;
        $published=DB::table('medicine_catalogue')->whereNotNull('verified_at')->whereNotNull('verified_by')->count();
        $metrics=['Consumer accounts'=>$accounts,'Active test Premium'=>$premium,'Basic accounts'=>$accounts-$premium,'Expired memberships'=>$this->consumers()->where('premium_until','<=',now())->count(),'Expiring in 7 days'=>$this->consumers()->where('premium_until','>',now())->where('premium_until','<=',now()->addDays(7))->count(),'Published medicines'=>$published,'Approved test pharmacies'=>DB::table('pharmacy_partners')->where('approved',true)->count()];
        $days=[]; $start=now()->startOfDay()->subDays(6);
        for($i=0;$i<7;$i++){ $day=$start->copy()->addDays($i); $days[]=['label'=>$day->format('D d'),'count'=>$this->consumers()->where('created_at','>=',$day)->where('created_at','<',$day->copy()->addDay())->count()]; }
        return $this->page('overview',compact('metrics','days','accounts','premium')+['openTickets'=>DB::table('ops_tickets')->whereIn('state',['open','in_progress'])->count(),'lastCheck'=>DB::table('ops_health_checks')->orderByDesc('id')->first(),'drafts'=>DB::table('medicine_catalogue')->count()-$published,'events'=>DB::table('platform_audit_events')->orderByDesc('id')->limit(6)->get(),'requests'=>DB::table('refill_requests')->select('status',DB::raw('count(*) as total'))->groupBy('status')->orderBy('status')->get()]);
    }
    public function accounts(Request $r) {
        $this->guard($r); $v=$r->validate(['q'=>'nullable|string|max:100','plan'=>'nullable|in:basic,premium,expired']); $q=trim($v['q']??''); $plan=$v['plan']??'';
        $rows=$this->consumers(); if($q!=='') $rows->where(fn($b)=>$b->where('name','like','%'.$q.'%')->orWhere('email','like','%'.$q.'%'));
        if($plan==='premium') { if(Pilot::enabled()) $rows->where('premium_until','>',now()); else $rows->whereRaw('1=0'); }
        if($plan==='basic' && Pilot::enabled()) $rows->where(fn($b)=>$b->whereNull('premium_until')->orWhere('premium_until','<=',now()));
        if($plan==='expired') $rows->where('premium_until','<=',now());
        return $this->page('accounts',['rows'=>$rows->orderByDesc('id')->paginate(25,['id','name','email','premium_until','created_at'])->appends($v),'q'=>$q,'plan'=>$plan]);
    }
    public function provision(Request $r) {
        $this->guard($r); Pilot::guard();
        $v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:254','password'=>['required','string','min:12',function($a,$value,$fail){if(strlen($value)>72)$fail('Password must not exceed 72 bytes.');}],'kind'=>'required|in:consumer,partner','confirmation'=>'required|accepted']);
        $email=strtolower(trim($v['email']));
        if(User::where('email',$email)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['email'=>'Account already exists.']);
        try { DB::transaction(function()use($r,$v,$email){$u=new User(['name'=>$v['name'],'email'=>$email,'password'=>$v['password']]); $u->is_admin=false; $u->is_partner=$v['kind']==='partner'; $u->save(); Pilot::audit($r->user(),'account.test_provisioned','account',$u->id);}); }
        catch(\Illuminate\Database\UniqueConstraintViolationException $e) {throw \Illuminate\Validation\ValidationException::withMessages(['email'=>'Account already exists.']);}
        return redirect($v['kind']==='partner'?'/admin/pharmacies':'/admin/accounts')->with('status','Fictional test account created. No email sent.');
    }
    public function revokeSessions(Request $r,int $id) {
        $this->guard($r); Pilot::guard(); $r->validate(['confirmation'=>'required|accepted']);
        DB::transaction(function()use($r,$id){$u=$this->consumers()->whereKey($id)->lockForUpdate()->firstOrFail(); $u->tokens()->delete(); Pilot::audit($r->user(),'account.mobile_sessions_revoked','account',$u->id);});
        return redirect('/admin/accounts')->with('status','Existing mobile access tokens revoked. The account can still sign in. Local device data is unaffected.');
    }
    public function catalogue(Request $r) {
        $this->guard($r); $v=$r->validate(['q'=>'nullable|string|max:100','state'=>'nullable|in:draft,published']); $q=trim($v['q']??''); $state=$v['state']??'';
        $rows=DB::table('medicine_catalogue'); if($q!=='') $rows->where(fn($b)=>$b->where('name','like','%'.$q.'%')->orWhere('generic_name','like','%'.$q.'%')->orWhere('manufacturer','like','%'.$q.'%'));
        if($state==='published') $rows->whereNotNull('verified_at')->whereNotNull('verified_by');
        if($state==='draft') $rows->where(fn($b)=>$b->whereNull('verified_at')->orWhereNull('verified_by'));
        return $this->page('catalogue',['rows'=>$rows->orderByDesc('id')->paginate(20)->appends($v),'q'=>$q,'state'=>$state]);
    }
    public function edit(Request $r,int $id) {
        $this->guard($r); $medicine=DB::table('medicine_catalogue')->find($id); abort_unless($medicine,404); return $this->page('edit',['medicine'=>$medicine]);
    }
    public function update(Request $r,int $id) {
        $this->guard($r); $v=$r->validate(['name'=>'required|string|max:150','generic_name'=>'nullable|string|max:150','strength'=>'nullable|string|max:80','manufacturer'=>'nullable|string|max:150','source_reference'=>'required|string|max:255','confirmation'=>'required|accepted']); unset($v['confirmation']);
        DB::transaction(function()use($r,$id,$v){$row=DB::table('medicine_catalogue')->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404); DB::table('medicine_catalogue')->where('id',$id)->update($v+['verified_at'=>null,'verified_by'=>null,'updated_at'=>now()]); Pilot::audit($r->user(),'catalogue.draft_updated','medicine',$id);});
        return redirect('/admin/medicines')->with('status','Medicine saved as a draft. A new verification is required.');
    }
    public function subscriptions(Request $r) {
        $this->guard($r); return $this->page('subscriptions',['premiumCount'=>Pilot::enabled()?$this->consumers()->where('premium_until','>',now())->count():0]);
    }
    public function pharmacies(Request $r) {
        $this->guard($r); return $this->page('pharmacies',['rows'=>DB::table('pharmacy_partners')->orderByDesc('id')->paginate(25)]);
    }
    public function requests(Request $r) {
        $this->guard($r); $status=$r->validate(['state'=>'nullable|string|max:24'])['state']??'';
        $rows=DB::table('refill_requests as r')->join('pharmacy_partners as p','p.id','=','r.pharmacy_partner_id'); if($status!=='')$rows->where('r.status',$status);
        return $this->page('requests',['rows'=>$rows->orderByDesc('r.id')->paginate(25,['r.id','r.status','r.created_at','r.updated_at','p.name as partner'])->appends(['state'=>$status]),'state'=>$status,'states'=>DB::table('refill_requests')->distinct()->orderBy('status')->pluck('status')]);
    }
    public function audit(Request $r) {
        $this->guard($r); $v=$r->validate(['type'=>'nullable|string|max:50']); $type=$v['type']??''; $rows=DB::table('platform_audit_events'); if($type!=='')$rows->where('subject_type',$type);
        return $this->page('audit',['rows'=>$rows->orderByDesc('id')->paginate(30)->appends($v),'type'=>$type,'types'=>DB::table('platform_audit_events')->distinct()->orderBy('subject_type')->pluck('subject_type')]);
    }
    public function system(Request $r) { $this->guard($r); return $this->page('system'); }
}
