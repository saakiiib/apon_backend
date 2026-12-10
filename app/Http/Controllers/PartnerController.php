<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
class PartnerController extends Controller {
    public function loginPage() {Pilot::guard(); return view('partner-login');}
    public function login(Request $r) {Pilot::guard(); $v=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:72']); if(!Auth::attempt(['email'=>strtolower(trim($v['email'])),'password'=>$v['password'],'is_partner'=>true,'is_admin'=>false])) return back()->withErrors(['email'=>'Invalid credentials.']); $r->session()->regenerate(); return redirect('/partner');}
    private function operator(Request $r) {Pilot::guard(); abort_unless($r->user()?->is_partner && !$r->user()->is_admin,403); $p=DB::table('pharmacy_partners')->where('operator_id',$r->user()->id)->where('approved',true)->first(); abort_unless($p,403,'Partner is not approved.'); return $p;}
    public function index(Request $r) {$p=$this->operator($r); $rows=DB::table('refill_requests')->where('pharmacy_partner_id',$p->id)->orderByDesc('id')->paginate(25); foreach($rows as $row) $row->description=Crypt::decryptString($row->request_cipher); return response()->view('partner-dashboard',['partner'=>$p,'requests'=>$rows])->header('Cache-Control','no-store, private');}
    public function action(Request $r,int $id) {
        $p=$this->operator($r); $v=$r->validate(['action'=>'required|in:review,quote,decline,simulate_complete','quote_paisa'=>'exclude_unless:action,quote|required|integer|min:1|max:10000000']);
        DB::transaction(function()use($r,$p,$id,$v){$locked=DB::table('pharmacy_partners')->where('id',$p->id)->lockForUpdate()->first(); abort_unless($locked && $locked->approved,403); $row=DB::table('refill_requests')->where('pharmacy_partner_id',$p->id)->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404);
            $next=match($v['action']){'review'=>$row->status==='submitted'?'reviewed':null,'quote'=>$row->status==='reviewed'?'quoted':null,'decline'=>in_array($row->status,['submitted','reviewed'],true)?'declined':null,'simulate_complete'=>$row->status==='confirmed'?'simulated_complete':null}; abort_unless($next,409,'Invalid state transition.');
            $updates=['status'=>$next,'updated_at'=>now()]; if($next==='quoted') $updates['quote_paisa']=$v['quote_paisa']; DB::table('refill_requests')->where('id',$id)->update($updates); Pilot::audit($r->user(),'refill.'.$next,'refill',$id);
        }); return back()->with('status','Simulation updated. No medicine is dispensed.');
    }
    public function logout(Request $r) {Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return redirect('/partner/login');}
}
