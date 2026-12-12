<?php
namespace Tests\Feature;
use App\Models\User;
use App\Support\ServiceAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class HealthOsV12Test extends TestCase {
    use RefreshDatabase;
    private function token(User $u): array {return ['Authorization'=>'Bearer '.$u->createToken('v12-test',['mobile'])->plainTextToken];}
    private function setting(string $key,string $value): void {DB::table('ops_settings')->updateOrInsert(['key'=>$key],['value'=>$value,'created_at'=>now(),'updated_at'=>now()]);}
    public function test_admin_rules_are_validated_and_audited(): void {
        config(['apon.care_pilot'=>true]);$u=User::factory()->create();$admin=User::factory()->create();$admin->is_admin=true;$admin->save();
        $payload=['services'=>array_replace(ServiceAccess::SERVICES,['documents'=>'free']),'intro_enabled'=>1,'intro_days'=>30,'confirmation'=>1];
        $this->actingAs($u,'web')->post('/admin/services',$payload)->assertForbidden();
        $this->actingAs($admin,'web')->get('/admin/services')->assertOk();
        $this->post('/admin/services',$payload)->assertRedirect();
        $this->getJson('/api/v1/plans')->assertJsonPath('service_policy.services.documents','free')->assertJsonPath('service_policy.intro_enabled',true);
        $this->assertDatabaseHas('platform_audit_events',['actor_id'=>$admin->id,'action'=>'service_policy.updated']);
        $payload['services']['personal_reminders']='premium';$this->post('/admin/services',$payload)->assertSessionHasErrors('services');
    }
    public function test_policy_enforces_writes_but_preserves_owned_records(): void {
        config(['apon.care_pilot'=>true]);$u=User::factory()->create();$h=$this->token($u);
        $profile=['kind'=>'profile','name'=>'Sample','relationship'=>'self','fictional'=>true];
        $this->postJson('/api/v1/care/entries',$profile,$h)->assertForbidden();
        $this->setting('service_profile','free');$id=$this->postJson('/api/v1/care/entries',$profile,$h)->assertCreated()->json('item.id');
        $this->setting('service_profile','disabled');$this->postJson('/api/v1/care/entries',$profile,$h)->assertForbidden();
        $this->getJson('/api/v1/care/entries?kind=profile',$h)->assertOk()->assertJsonPath('items.0.id',$id);
        $this->deleteJson('/api/v1/care/entries/'.$id,[],$h)->assertNoContent();
    }
    public function test_intro_is_opt_in_one_time_and_approved_only(): void {
        config(['apon.care_pilot'=>true]);$u=User::factory()->unverified()->create();$h=$this->token($u);
        $path='/api/v1/membership/intro';$payload=['confirmation'=>true];
        $this->postJson($path,$payload,$h)->assertConflict();
        $this->setting('intro_enabled','1');$this->setting('intro_days','30');$this->postJson($path,$payload,$h)->assertConflict();
        $u->intro_approved=true;$u->save();$this->app['auth']->forgetGuards();
        $this->postJson($path,$payload,$h)->assertCreated()->assertJsonPath('premium_active',true);
        $this->assertNotNull($u->fresh()->intro_claimed_at);$this->assertTrue($u->fresh()->premium_until->isFuture());
        $this->assertDatabaseHas('membership_changes',['user_id'=>$u->id,'action'=>'intro_claim']);
        $this->travel(31)->days();$this->app['auth']->forgetGuards();
        $this->postJson($path,$payload,$h)->assertConflict();
        $this->assertDatabaseCount('membership_changes',1);
    }
    public function test_catalogue_detail_is_verified_and_policy_applies(): void {
        config(['apon.care_pilot'=>true]);$reviewer=User::factory()->create();$u=User::factory()->create();
        $published=DB::table('medicine_catalogue')->insertGetId(['name'=>'Sample brand','generic_name'=>'Sample generic','manufacturer'=>'Sample manufacturer','source_reference'=>'Test source','verified_at'=>now(),'verified_by'=>$reviewer->id]);
        $draft=DB::table('medicine_catalogue')->insertGetId(['name'=>'Draft','source_reference'=>'Test source']);
        $this->getJson('/api/v1/catalogue?q=manufacturer')->assertOk()->assertJsonCount(1,'data');
        $this->getJson('/api/v1/catalogue/'.$draft)->assertNotFound();
        $this->getJson('/api/v1/catalogue/'.$published)->assertOk()->assertJsonPath('item.name','Sample brand');
        $this->setting('service_catalogue','premium');$this->getJson('/api/v1/catalogue/'.$published)->assertForbidden();
        $h=$this->token($u);$this->app['auth']->forgetGuards();$this->getJson('/api/v1/catalogue/'.$published,$h)->assertForbidden();
        $u->premium_until=now()->addDay();$u->save();$this->app['auth']->forgetGuards();$this->getJson('/api/v1/catalogue/'.$published,$h)->assertOk();
    }
}
