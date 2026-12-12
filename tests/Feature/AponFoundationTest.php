<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class AponFoundationTest extends TestCase {
    use RefreshDatabase;
    public function test_v3_service_status_exposes_no_health_data():void {
        $this->getJson('/api/v1/status')->assertOk()->assertJsonPath('release','V6-RC1')->assertJsonPath('medical_sync_enabled',false)->assertJsonPath('premium_checkout_enabled',false)->assertJsonPath('pharmacy_orders_enabled',false);
    }
    public function test_unscoped_consumer_token_is_rejected():void {
        $u=User::factory()->create(); $token=$u->createToken('test',['other'])->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
    }
    public function test_two_plans_and_checkout_disabled():void { $this->getJson('/api/v1/plans')->assertOk()->assertJsonCount(2,'plans')->assertJsonPath('plans.0.id','basic')->assertJsonPath('premium_checkout_enabled',false); }
    public function test_signup_is_closed_by_default():void { config(['apon.staging_signup'=>false]); $this->postJson('/api/v1/auth/register',[])->assertForbidden(); }
    public function test_consumer_cannot_escalate_role_or_plan():void { config(['apon.staging_signup'=>true]); $this->postJson('/api/v1/auth/register',['name'=>'Test','email'=>'test@example.test','password'=>'not-a-real-password','is_admin'=>true,'plan'=>'premium'])->assertCreated()->assertJsonPath('account.plan','basic'); $this->assertDatabaseHas('users',['email'=>'test@example.test','is_admin'=>false]); }
    public function test_me_requires_auth_and_returns_self():void { $this->getJson('/api/v1/me')->assertUnauthorized(); $u=User::factory()->create(); Sanctum::actingAs($u,['mobile']); $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('account.id',$u->id); $this->get('/admin')->assertForbidden(); }
    public function test_catalogue_only_published():void { $u=User::factory()->create(); DB::table('medicine_catalogue')->insert(['name'=>'Draft','source_reference'=>'test']); DB::table('medicine_catalogue')->insert(['name'=>'Published','source_reference'=>'test','verified_at'=>now(),'verified_by'=>$u->id]); $this->getJson('/api/v1/catalogue')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.name','Published'); }
    public function test_admin_draft_and_publish_are_audited():void { $u=User::factory()->create(); $u->is_admin=true; $u->save(); $this->actingAs($u)->post('/admin/catalogue',['name'=>'Test catalogue item','source_reference'=>'Test source'])->assertRedirect(); $id=DB::table('medicine_catalogue')->value('id'); $this->post('/admin/catalogue/'.$id.'/review',['action'=>'publish','confirmation'=>'1'])->assertRedirect(); $this->assertDatabaseHas('platform_audit_events',['action'=>'catalogue.publish','subject_id'=>$id]); $this->getJson('/api/v1/catalogue')->assertJsonCount(1,'data'); }
    public function test_delete_removes_account_and_tokens():void { $u=User::factory()->create(['password'=>'test-password-123']); $token=$u->createToken('test',['mobile'])->plainTextToken; $this->withToken($token)->deleteJson('/api/v1/me',['password'=>'test-password-123'])->assertNoContent(); $this->assertDatabaseMissing('users',['id'=>$u->id]); $this->assertDatabaseCount('personal_access_tokens',0); }
}
