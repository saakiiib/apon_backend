<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Operations;
use App\Support\Pilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class AdminOperationsController extends Controller {
    private function page(string $section,array $data=[]) {return response()->view('admin.operations',['section'=>$section]+$data)->header('Cache-Control','private, no-store');}
    private function done(string $url,string $message) {return redirect('/admin/'.$url)->with('status',$message);}
    private function audit(Request $r,string $action,string $type,int $id): void {Pilot::audit($r->user(),$action,$type,$id);}
    private function roles(): array {return array_diff(array_keys(AdminAccess::ROLES),['disabled']);}
    public function staff() {return $this->page('staff',['rows'=>User::where('is_admin',true)->where('is_partner',false)->orderBy('id')->paginate(25)]);}
    public function createStaff(Request $r) {
        $v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:254','password'=>['required','string','min:12',function($a,$v,$fail){if(strlen($v)>72)$fail('Password must not exceed 72 bytes.');}],'role'=>['required',Rule::in($this->roles())],'confirmation'=>'required|accepted']);
        $email=strtolower(trim($v['email']));
        try {DB::transaction(function()use($r,$v,$email){$u=new User(['name'=>$v['name'],'email'=>$email,'password'=>$v['password']]);$u->is_admin=true;$u->is_partner=false;$u->admin_role=$v['role'];$u->save();$this->audit($r,'staff.created','staff',$u->id);});}
        catch(\Illuminate\Database\UniqueConstraintViolationException $e){throw ValidationException::withMessages(['email'=>'Account already exists.']);}
        return $this->done('staff','Restricted staff account created. No email sent.');
    }
    public function changeRole(Request $r,int $id) {
        $v=$r->validate(['role'=>['required',Rule::in(array_keys(AdminAccess::ROLES))],'confirmation'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$v){$u=User::where('is_admin',true)->where('is_partner',false)->whereNotNull('admin_role')->whereIn('admin_role',array_keys(AdminAccess::ROLES))->whereKey($id)->lockForUpdate()->firstOrFail();$u->admin_role=$v['role'];$u->admin_session_version=(int)$u->admin_session_version+1;$u->save();$u->tokens()->delete();$this->audit($r,'staff.role_changed','staff',$id);});
        return $this->done('staff','Role updated. Existing staff sessions must sign in again.');
    }
    public function tickets(Request $r) {
        $state=$r->validate(['state'=>'nullable|in:open,in_progress,resolved'])['state']??'';
        $rows=DB::table('ops_tickets');if($state!=='')$rows->where('state',$state);$rows=$rows->orderByDesc('id')->paginate(25)->appends(['state'=>$state]);
        foreach($rows as $row)$row->summary=Crypt::decryptString($row->summary);
        $staff=User::where('is_admin',true)->where('is_partner',false)->where('admin_role','support')->orderBy('name')->get(['id','name']);
        return $this->page('tickets',compact('rows','state','staff'));
    }
    public function createTicket(Request $r) {
        $v=$r->validate(['category'=>'required|in:account,app,subscription,partner,other','priority'=>'required|in:normal,high','summary'=>'required|string|max:500','confirmation'=>'required|accepted']);unset($v['confirmation']);$v['summary']=Crypt::encryptString($v['summary']);
        DB::transaction(function()use($r,$v){$id=DB::table('ops_tickets')->insertGetId($v+['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'ticket.created','ticket',$id);});return $this->done('tickets','Internal support ticket created.');
    }
    public function updateTicket(Request $r,int $id) {
        $v=$r->validate(['state'=>'required|in:open,in_progress,resolved','assigned_to'=>'nullable|integer']);
        DB::transaction(function()use($r,$v,$id){$row=DB::table('ops_tickets')->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);if(!empty($v['assigned_to']))abort_unless(User::whereKey($v['assigned_to'])->where('is_admin',true)->where('is_partner',false)->where('admin_role','support')->exists(),422);DB::table('ops_tickets')->where('id',$id)->update(['state'=>$v['state'],'assigned_to'=>$v['assigned_to']??null,'updated_at'=>now()]);$this->audit($r,'ticket.updated','ticket',$id);});return $this->done('tickets','Ticket updated.');
    }
    public function content() {return $this->page('content',['items'=>DB::table('ops_content')->get()->keyBy('slot')]);}
    public function saveContent(Request $r) {
        $v=$r->validate(['slot'=>['required',Rule::in(array_keys(Operations::SLOTS))],'draft'=>'required|string|max:1000']);
        DB::transaction(function()use($r,$v){$now=now();DB::table('ops_content')->insertOrIgnore(['slot'=>$v['slot'],'draft'=>$v['draft'],'created_at'=>$now,'updated_at'=>$now]);$row=DB::table('ops_content')->where('slot',$v['slot'])->lockForUpdate()->first();DB::table('ops_content')->where('id',$row->id)->update(['draft'=>$v['draft'],'updated_at'=>$now]);$this->audit($r,'content.draft_saved','content',$row->id);});return $this->done('content','Draft saved. Published content is unchanged.');
    }
    public function publishContent(Request $r,int $id) {
        $v=$r->validate(['action'=>'required|in:publish,unpublish','confirmation'=>'required|accepted','draft_hash'=>'required|string|size:64']);
        DB::transaction(function()use($r,$v,$id){$row=DB::table('ops_content')->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless(hash_equals(hash('sha256',$row->draft),$v['draft_hash']),409,'Draft changed. Review again.');DB::table('ops_content')->where('id',$id)->update(['published'=>$v['action']==='publish'?$row->draft:null,'published_at'=>$v['action']==='publish'?now():null,'updated_at'=>now()]);$this->audit($r,'content.'.$v['action'],'content',$id);});return $this->done('content','Publication updated.');
    }
    public function settings() {return $this->page('settings',['settings'=>Operations::settings()]);}
    public function saveSettings(Request $r) {
        $v=$r->validate(['premium_monthly_bdt'=>'required|integer|min:1|max:100000','premium_annual_bdt'=>'required|integer|min:1|max:1000000','scenario_fee_bps'=>'required|integer|min:0|max:10000','ios_version'=>['required','regex:/^\d{1,4}\.\d{1,4}\.\d{1,4}$/'],'android_version'=>['required','regex:/^\d{1,4}\.\d{1,4}\.\d{1,4}$/'],'confirmation'=>'required|accepted']);unset($v['confirmation']);
        DB::transaction(function()use($r,$v){foreach($v as $key=>$value){$now=now();DB::table('ops_settings')->insertOrIgnore(['key'=>$key,'value'=>(string)$value,'created_at'=>$now,'updated_at'=>$now]);$row=DB::table('ops_settings')->where('key',$key)->lockForUpdate()->first();DB::table('ops_settings')->where('id',$row->id)->update(['value'=>(string)$value,'updated_at'=>$now]);$this->audit($r,'settings.updated','setting',$row->id);}});return $this->done('settings','Advisory settings saved. No live checkout or forced update enabled.');
    }
    public function importPage() {return $this->page('import');}
    public function importCsv(Request $r) {
        $r->validate(['csv'=>'required|file|max:256','confirmation'=>'required|accepted']);$file=$r->file('csv');$stream=fopen($file->getRealPath(),'rb');abort_unless($stream,422);
        $columns=['name','generic_name','strength','manufacturer','source_reference'];$items=[];$seen=[];
        try {$header=fgetcsv($stream,0,',','"','');if($header)$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);if($header!==$columns)throw ValidationException::withMessages(['csv'=>'CSV header must match the template exactly.']);
            while(($row=fgetcsv($stream,0,',','"',''))!==false){if($row===[null])continue;$line=count($items)+2;if(count($row)!==5||count($items)>=200)throw ValidationException::withMessages(['csv'=>'Invalid column count or more than 200 entries.']);foreach($row as $cell){if(!is_string($cell)||!mb_check_encoding($cell,'UTF-8')||preg_match('/[\x00-\x1F\x7F]/',$cell))throw ValidationException::withMessages(['csv'=>'Invalid text in entry '.$line.'.']);}$item=array_combine($columns,array_map('trim',$row));$validator=Validator::make($item,['name'=>'required|string|max:150','generic_name'=>'nullable|string|max:150','strength'=>'nullable|string|max:80','manufacturer'=>'nullable|string|max:150','source_reference'=>'required|string|max:255']);if($validator->fails())throw ValidationException::withMessages(['csv'=>'Invalid field in entry '.$line.'.']);$key=hash('sha256',json_encode(array_map(fn($x)=>mb_strtolower($x),$item)));if(isset($seen[$key]))throw ValidationException::withMessages(['csv'=>'Duplicate entry within file.']);$seen[$key]=true;$items[]=$item;}
        }finally{fclose($stream);}if(!$items)throw ValidationException::withMessages(['csv'=>'No entries found.']);
        DB::transaction(function()use($r,$items){foreach($items as $item){$id=DB::table('medicine_catalogue')->insertGetId($item+['created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'catalogue.csv_draft','medicine',$id);}});return $this->done('medicines',count($items).' unpublished drafts imported. Check duplicate entries against existing catalogue before verification.');
    }
    private function totals(): array {
        $ledger=DB::table('ops_test_ledger')->where('state','recorded');$gross=(int)(clone $ledger)->where('kind','subscription')->sum('amount_paisa');$refund=(int)(clone $ledger)->where('kind','refund')->sum('amount_paisa');return ['Test subscription entries'=>$gross,'Test refund entries'=>$refund,'Net test ledger'=>$gross-$refund];
    }
    public function finance() {
        $settings=Operations::settings();$bps=(int)$settings['scenario_fee_bps'];$totals=$this->totals();
        $partners=DB::table('refill_requests as r')->join('pharmacy_partners as p','p.id','=','r.pharmacy_partner_id')->where('r.status','simulated_complete')->whereNotNull('r.quote_paisa')->select('p.id','p.name',DB::raw('COUNT(*) as total'),DB::raw('SUM(r.quote_paisa) as quote_total'))->groupBy('p.id','p.name')->orderBy('p.id')->paginate(25,['*'],'partner_page');
        return $this->page('finance',compact('settings','bps','totals','partners')+['rows'=>DB::table('ops_test_ledger')->orderByDesc('id')->paginate(25)]);
    }
    public function recordLedger(Request $r) {
        Pilot::guard();$v=$r->validate(['reference'=>['required','regex:/^TEST-[A-Z0-9-]{1,55}$/'],'kind'=>'required|in:subscription,refund','amount_paisa'=>'required|integer|min:1|max:100000000','confirmation'=>'required|accepted']);unset($v['confirmation']);
        try{DB::transaction(function()use($r,$v){$id=DB::table('ops_test_ledger')->insertGetId($v+['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'finance.test_entry_created','test_ledger',$id);});}catch(\Illuminate\Database\UniqueConstraintViolationException $e){throw ValidationException::withMessages(['reference'=>'Test reference already recorded.']);}return $this->done('finance','Fictional ledger entry recorded. No money moved.');
    }
    public function voidLedger(Request $r,int $id) {
        Pilot::guard();$r->validate(['confirmation'=>'required|accepted']);DB::transaction(function()use($r,$id){$row=DB::table('ops_test_ledger')->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless($row->state==='recorded',409);DB::table('ops_test_ledger')->where('id',$id)->update(['state'=>'void','updated_at'=>now()]);$this->audit($r,'finance.test_entry_voided','test_ledger',$id);});return $this->done('finance','Test entry voided, not deleted.');
    }
    public function exportFinance(Request $r) {
        $this->audit($r,'finance.test_exported','test_ledger',0);
        return response()->streamDownload(function(){$f=fopen('php://output','w');fputcsv($f,['reference','kind','amount_paisa','state','created_at'],',','"','');foreach(DB::table('ops_test_ledger')->orderBy('id')->cursor() as $row)fputcsv($f,[$row->reference,$row->kind,$row->amount_paisa,$row->state,$row->created_at],',','"','');fclose($f);},'healthos-fictional-ledger.csv',['Content-Type'=>'text/csv','Cache-Control'=>'private, no-store']);
    }
    public function monitor() {return $this->page('monitor',['checks'=>DB::table('ops_health_checks')->orderByDesc('id')->limit(30)->get(),'backups'=>DB::table('ops_backup_checks')->orderByDesc('id')->limit(20)->get()]);}
    public function runCheck(Request $r) {$id=Operations::check();$this->audit($r,'system.probe_run','health_check',$id);return $this->done('monitor','Local diagnostic recorded. This is not an external uptime check.');}
    public function backup(Request $r) {
        $v=$r->validate(['kind'=>'required|in:backup,restore_test','reference'=>['required','regex:/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/'],'performed_at'=>'required|date_format:Y-m-d\TH:i|before_or_equal:now','confirmation'=>'required|accepted']);unset($v['confirmation']);$v['performed_at']=\Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i',$v['performed_at'])->startOfMinute();
        DB::transaction(function()use($r,$v){$id=DB::table('ops_backup_checks')->insertGetId($v+['actor_id'=>$r->user()->id,'created_at'=>now()]);$this->audit($r,'system.backup_attested','backup_check',$id);});return $this->done('monitor','Manual attestation recorded. No backup or restore was executed.');
    }
}
