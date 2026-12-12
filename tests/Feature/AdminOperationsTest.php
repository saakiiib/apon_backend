<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AdminOperationsTest extends TestCase {
    use RefreshDatabase;
    private function admin(?string $role=null): User {$u=User::factory()->create();$u->is_admin=true;$u->admin_role=$role;$u->save();return $u;}
    private function staff(string $role): User {$u=$this->admin($role);$this->actingAs($u)->withSession(['ops_admin_session_version'=>0]);return $u;}
    public function test_all_new_pages_require_auth_and_render_for_super_admin():void {
        $paths=['staff','tickets','content','settings','medicines/import','finance','monitor'];
        foreach($paths as $path)$this->get('/admin/'.$path)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());foreach($paths as $path)$this->get('/admin/'.$path)->assertForbidden();
        $this->actingAs($this->admin());foreach($paths as $path)$this->get('/admin/'.$path)->assertOk()->assertSee('Management workspace');
    }
    public function test_support_cannot_bypass_permissions_with_direct_requests():void {
        $this->staff('support');$this->get('/admin/tickets')->assertOk()->assertDontSee('Finance · sandbox');
        foreach(['','/accounts','/medicines','/subscriptions','/pharmacies','/requests','/audit','/system','/staff','/content','/settings','/finance','/monitor','/pilot'] as $path)$this->get('/admin'.$path)->assertForbidden();
        foreach(['/admin/staff','/admin/staff/1/role','/admin/catalogue','/admin/catalogue/1/review','/admin/pilot/grant','/admin/pilot/partners','/admin/accounts/provision','/admin/finance/ledger','/admin/content','/admin/monitor/check'] as $path)$this->post($path,[])->assertForbidden();
        $this->post('/admin/tickets',['category'=>'app','priority'=>'normal','summary'=>'Fictional UI issue','confirmation'=>1])->assertRedirect('/admin/tickets');
        $id=DB::table('ops_tickets')->value('id');$this->assertNotSame('Fictional UI issue',DB::table('ops_tickets')->value('summary'));
        $this->post('/admin/tickets/'.$id,['state'=>'resolved'])->assertRedirect('/admin/tickets');$this->assertDatabaseHas('ops_tickets',['id'=>$id,'state'=>'resolved']);
    }
    public function test_staff_creation_cannot_grant_super_admin_or_promote_consumer():void {
        $a=$this->admin();$this->actingAs($a);$data=['name'=>'Test Staff','email'=>'staff@example.test','password'=>'test-password-123','role'=>'super','confirmation'=>1];
        $this->post('/admin/staff',$data)->assertSessionHasErrors('role');$data['role']='finance';$this->post('/admin/staff',$data+['is_admin'=>false])->assertRedirect('/admin/staff');
        $u=User::where('email',$data['email'])->firstOrFail();$this->assertTrue($u->is_admin);$this->assertSame('finance',$u->admin_role);
        $this->post('/admin/staff/'.$a->id.'/role',['role'=>'disabled','confirmation'=>1])->assertNotFound();
        $this->post('/admin/staff/'.$u->id.'/role',['role'=>'support','confirmation'=>1])->assertRedirect('/admin/staff');
        $this->actingAs($u->fresh())->withSession(['ops_admin_session_version'=>0])->get('/admin/tickets')->assertForbidden();
        $this->withSession(['ops_admin_session_version'=>1])->get('/admin/tickets')->assertOk();
        $this->actingAs($a)->post('/admin/staff/'.$u->id.'/role',['role'=>'disabled','confirmation'=>1])->assertRedirect('/admin/staff');
        $this->actingAs($u->fresh())->withSession(['ops_admin_session_version'=>2])->get('/admin/tickets')->assertForbidden();
    }
    public function test_staff_sign_in_redirect_and_mobile_denial():void {
        $u=$this->admin('finance');$this->post('/admin/login',['email'=>$u->email,'password'=>'password'])->assertRedirect('/admin/finance');
        $this->get('/admin/finance')->assertOk();$this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->postJson('/api/v1/auth/login',['email'=>$u->email,'password'=>'password'])->assertUnprocessable();
    }
    public function test_csv_import_is_atomic_and_draft_only():void {
        $this->staff('catalogue');$head="name,generic_name,strength,manufacturer,source_reference\n";
        $file=UploadedFile::fake()->createWithContent('medicines.csv',$head."Fictional A,Generic,Label,Maker,Test source\nMissing,,,,\n");
        $this->post('/admin/medicines/import',['csv'=>$file,'confirmation'=>1])->assertSessionHasErrors('csv');$this->assertDatabaseCount('medicine_catalogue',0);
        $file=UploadedFile::fake()->createWithContent('medicines.csv',$head."Fictional A,Generic,Label,Maker,Test source\n");
        $this->post('/admin/medicines/import',['csv'=>$file,'confirmation'=>1])->assertRedirect('/admin/medicines');$this->assertDatabaseHas('medicine_catalogue',['name'=>'Fictional A','verified_by'=>null,'verified_at'=>null]);$this->getJson('/api/v1/catalogue')->assertJsonCount(0,'data');
    }
    public function test_content_is_draft_until_published_and_escaped():void {
        $this->staff('content');$draft='<script>fictional</script>';$this->post('/admin/content',['slot'=>'landing_intro','draft'=>$draft])->assertRedirect('/admin/content');
        $this->get('/')->assertDontSee($draft,false);$id=DB::table('ops_content')->value('id');
        $this->post('/admin/content/'.$id.'/publish',['action'=>'publish','confirmation'=>1,'draft_hash'=>str_repeat('0',64)])->assertStatus(409);
        $this->post('/admin/content/'.$id.'/publish',['action'=>'publish','confirmation'=>1,'draft_hash'=>hash('sha256',$draft)])->assertRedirect('/admin/content');$this->get('/')->assertSee($draft)->assertDontSee($draft,false);
        $this->post('/admin/content/'.$id.'/publish',['action'=>'unpublish','confirmation'=>1,'draft_hash'=>hash('sha256',$draft)])->assertRedirect('/admin/content');$this->get('/')->assertDontSee($draft);
    }
    public function test_finance_is_sandbox_only_and_void_is_audited():void {
        $this->staff('finance');$data=['reference'=>'TEST-001','kind'=>'subscription','amount_paisa'=>14900,'confirmation'=>1];
        config(['apon.care_pilot'=>false]);$this->post('/admin/finance/ledger',$data)->assertForbidden();config(['apon.care_pilot'=>true]);
        $this->post('/admin/finance/ledger',$data)->assertRedirect('/admin/finance');$this->post('/admin/finance/ledger',$data)->assertSessionHasErrors('reference');$this->assertDatabaseCount('ops_test_ledger',1);
        $this->get('/admin/finance')->assertOk()->assertSee('149.00');$id=DB::table('ops_test_ledger')->value('id');$this->post('/admin/finance/ledger/'.$id.'/void',['confirmation'=>1])->assertRedirect('/admin/finance');$this->assertDatabaseHas('ops_test_ledger',['id'=>$id,'state'=>'void']);$this->assertDatabaseHas('platform_audit_events',['action'=>'finance.test_entry_voided','subject_id'=>$id]);$this->get('/admin/finance/export')->assertDownload('healthos-fictional-ledger.csv');
        $this->getJson('/api/v1/plans')->assertJsonPath('premium_checkout_enabled',false)->assertJsonPath('pharmacy_orders_enabled',false);
    }
    public function test_settings_advisory_and_monitoring():void {
        $this->actingAs($this->admin());$this->post('/admin/settings',['premium_monthly_bdt'=>159,'premium_annual_bdt'=>1599,'scenario_fee_bps'=>250,'ios_version'=>'1.6.0','android_version'=>'1.6.0','confirmation'=>1])->assertRedirect('/admin/settings');
        $this->getJson('/api/v1/app-info')->assertJsonPath('ios_version','1.6.0')->assertJsonPath('force_update',false);$this->getJson('/api/v1/plans')->assertJsonPath('plans.1.monthly_bdt',159);
        $this->post('/admin/monitor/check')->assertRedirect('/admin/monitor');$this->assertDatabaseCount('ops_health_checks',1);
        $this->post('/admin/monitor/backup',['kind'=>'restore_test','reference'=>'TEST-RESTORE','performed_at'=>now()->subHour()->format('Y-m-d\TH:i'),'confirmation'=>1])->assertRedirect('/admin/monitor');$this->assertDatabaseHas('ops_backup_checks',['kind'=>'restore_test','reference'=>'TEST-RESTORE']);
    }
}
