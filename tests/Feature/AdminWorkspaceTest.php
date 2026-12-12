<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AdminWorkspaceTest extends TestCase {
    use RefreshDatabase;
    private function admin(): User {$u=User::factory()->create();$u->is_admin=true;$u->save();return $u;}
    public function test_workspace_requires_admin_and_renders_pages(): void {
        $paths=['/admin','/admin/accounts','/admin/medicines','/admin/subscriptions','/admin/pharmacies','/admin/requests','/admin/audit','/admin/system'];
        $consumer=User::factory()->create();
        foreach($paths as $p)$this->get($p)->assertRedirect('/admin/login');
        $this->actingAs($consumer); foreach($paths as $p)$this->get($p)->assertForbidden();
        $this->actingAs($this->admin()); foreach($paths as $p)$this->get($p)->assertOk()->assertSee('MANAGEMENT WORKSPACE',false);
    }
    public function test_edit_requires_reverification_and_is_audited(): void {
        $a=$this->admin();$id=DB::table('medicine_catalogue')->insertGetId(['name'=>'Original','source_reference'=>'test','verified_by'=>$a->id,'verified_at'=>now()]);
        $this->actingAs($a)->get('/admin/medicines/'.$id.'/edit')->assertOk();
        $this->post('/admin/medicines/'.$id.'/edit',['name'=>'Changed','source_reference'=>'test','confirmation'=>'1'])->assertRedirect('/admin/medicines');
        $this->assertDatabaseHas('medicine_catalogue',['id'=>$id,'name'=>'Changed','verified_at'=>null,'verified_by'=>null]);
        $this->assertDatabaseHas('platform_audit_events',['action'=>'catalogue.draft_updated','subject_id'=>$id]);
        $this->getJson('/api/v1/catalogue')->assertJsonCount(0,'data');
    }
    public function test_provision_and_revoke_require_pilot_and_do_not_escalate(): void {
        $a=$this->admin();$this->actingAs($a);$data=['name'=>'Fictional','email'=>'fictional@example.test','password'=>'test-password-123','kind'=>'consumer','confirmation'=>'1','is_admin'=>true];
        config(['apon.care_pilot'=>false]);$this->post('/admin/accounts/provision',$data)->assertForbidden();
        config(['apon.care_pilot'=>true]);$this->post('/admin/accounts/provision',$data)->assertRedirect('/admin/accounts');
        $u=User::where('email',$data['email'])->firstOrFail();$this->assertFalse($u->is_admin);$this->assertFalse($u->is_partner);$u->createToken('test',['mobile']);
        $this->post('/admin/accounts/'.$u->id.'/revoke-sessions',['confirmation'=>'1'])->assertRedirect('/admin/accounts');$this->assertSame(0,$u->tokens()->count());
        $this->post('/admin/accounts/'.$a->id.'/revoke-sessions',['confirmation'=>'1'])->assertNotFound();
    }
    public function test_subscription_grant_accepts_form_string_days(): void {
        $a=$this->admin();$u=User::factory()->create();
        $this->actingAs($a)->post('/admin/pilot/grant',['email'=>$u->email,'days'=>'30'])->assertRedirect();
        $this->assertTrue($u->fresh()->premium_until?->isFuture()===true);
        $this->post('/admin/pilot/grant',['email'=>$u->email,'days'=>'0'])->assertRedirect();
        $this->assertNull($u->fresh()->premium_until);
    }
}
