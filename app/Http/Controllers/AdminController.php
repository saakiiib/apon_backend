<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
class AdminController extends Controller {
    public function loginPage() { return response()->view('admin-login')->header('Cache-Control','private, no-store'); }
    public function login(Request $r) {
        $v=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:128']);
        if (strlen($v['password'])>72 || !Auth::attempt(['email'=>strtolower(trim($v['email'])),'password'=>$v['password'],'is_admin'=>true,'is_partner'=>false])) return back()->withErrors(['email'=>'Invalid credentials.']);
        if (!AdminAccess::active($r->user())) { Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return back()->withErrors(['email'=>'Invalid credentials.']); }
        $r->session()->regenerate(); $r->session()->put('ops_admin_session_version',(int)$r->user()->admin_session_version); return redirect(AdminAccess::home($r->user()));
    }
    private function admin(Request $r): void { abort_unless($r->user()?->is_admin && !$r->user()->is_partner,403); }
    public function dashboard(Request $r) {
        $this->admin($r);
        return view('admin-dashboard',['accounts'=>User::where('is_admin',false)->where('is_partner',false)->count(),'verified'=>DB::table('medicine_catalogue')->whereNotNull('verified_at')->whereNotNull('verified_by')->count(),'catalogue'=>DB::table('medicine_catalogue')->orderByDesc('id')->paginate(20),'events'=>DB::table('platform_audit_events')->where('subject_type','medicine')->orderByDesc('id')->limit(10)->get()]);
    }
    public function create(Request $r) {
        $this->admin($r); $v=$r->validate(['name'=>'required|string|max:150','generic_name'=>'nullable|string|max:150','strength'=>'nullable|string|max:80','manufacturer'=>'nullable|string|max:150','source_reference'=>'required|string|max:255']);
        DB::transaction(function() use($r,$v){ $id=DB::table('medicine_catalogue')->insertGetId($v+['created_at'=>now(),'updated_at'=>now()]); $this->audit($r,'catalogue.draft_created',$id); });
        return back()->with('status','Draft created. Not visible in the app.');
    }
    public function review(Request $r,int $id) {
        $this->admin($r); $v=$r->validate(['action'=>'required|in:publish,unpublish','confirmation'=>'exclude_unless:action,publish|required|accepted']);
        DB::transaction(function() use($r,$id,$v){
            $row=DB::table('medicine_catalogue')->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404);
            $publish=$v['action']==='publish';
            DB::table('medicine_catalogue')->where('id',$id)->update(['verified_at'=>$publish?now():null,'verified_by'=>$publish?$r->user()->id:null,'updated_at'=>now()]);
            $this->audit($r,'catalogue.'.$v['action'],$id);
        }); return back()->with('status','Catalogue updated.');
    }
    private function audit(Request $r,string $action,int $id): void { DB::table('platform_audit_events')->insert(['actor_id'=>$r->user()->id,'action'=>$action,'subject_type'=>'medicine','subject_id'=>$id,'created_at'=>now(),'updated_at'=>now()]); }
    public function logout(Request $r) { $this->admin($r); Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return redirect('/admin/login'); }
}
