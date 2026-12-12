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
    public function test_pilot_grant_accepts_string_days_from_browser_form(): void {
        // Real <form> posts send days as a string ("7"); Carbon's addDays()
        // requires int|float, so the controller must cast before calling it.
        $a=$this->admin(); $consumer=User::factory()->create();
        config(['apon.care_pilot'=>true]);
        $this->actingAs($a)->from('/admin/subscriptions')
            ->post('/admin/pilot/grant',['email'=>$consumer->email,'days'=>'7'])
            ->assertRedirect('/admin/subscriptions')
            ->assertSessionHas('status','Test entitlement updated. No payment taken.');
        $consumer->refresh();
        $this->assertNotNull($consumer->premium_until);
        $this->assertTrue($consumer->premium_until->greaterThan(now()->addDays(6)));
        $this->assertTrue($consumer->premium_until->lessThan(now()->addDays(8)));
        $this->assertDatabaseHas('platform_audit_events',['action'=>'premium.staging_grant','subject_id'=>$consumer->id]);
        $this->from('/admin/subscriptions')
            ->post('/admin/pilot/grant',['email'=>$consumer->email,'days'=>'0'])
            ->assertRedirect('/admin/subscriptions');
        $this->assertNull($consumer->fresh()->premium_until);
    }
    public function test_membership_extend_accepts_string_days_from_browser_form(): void {
        // Extend receives days as a string from the form too; addDays() needs the cast.
        $a=$this->admin(); $consumer=User::factory()->create(['premium_until'=>now()->addDays(10)]);
        config(['apon.care_pilot'=>true]);
        $this->actingAs($a)->from('/admin/accounts/'.$consumer->id.'/membership')
            ->post('/admin/accounts/'.$consumer->id.'/membership',['action'=>'extend','days'=>'30','reason'=>'Regression test','confirmation'=>'1'])
            ->assertRedirect('/admin/accounts/'.$consumer->id.'/membership')
            ->assertSessionHas('status','Test membership updated. No payment collected.');
        $consumer->refresh();
        $this->assertTrue($consumer->premium_until->greaterThan(now()->addDays(39)));
        $this->assertTrue($consumer->premium_until->lessThan(now()->addDays(41)));
        $this->assertDatabaseHas('platform_audit_events',['action'=>'premium.extend','subject_id'=>$consumer->id]);
    }
}
