<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class HealthOsV11Test extends TestCase {
    use RefreshDatabase;
    private function member(bool $premium=true): User {
        $u=User::factory()->create(); if($premium){$u->premium_until=now()->addDays(10);$u->save();} return $u;
    }
    private function bearer(User $u): array {return ['Authorization'=>'Bearer '.$u->createToken('v11-test',['mobile'])->plainTextToken];}
    public function test_membership_is_complimentary_audited_and_reversible(): void {
        config(['apon.care_pilot'=>true]); $u=$this->member(false); $admin=User::factory()->create();$admin->is_admin=true;$admin->save();
        $path='/admin/accounts/'.$u->id.'/membership';
        $this->actingAs($u,'web')->get($path)->assertForbidden();
        $this->actingAs($admin,'web')->get($path)->assertOk();
        $this->post($path,['action'=>'grant','expiry'=>now()->addDays(10)->toDateString(),'reason'=>'QA access','confirmation'=>1])->assertRedirect($path);
        $this->assertTrue($u->fresh()->premium_until->isFuture());
        $this->assertDatabaseHas('membership_changes',['user_id'=>$u->id,'actor_id'=>$admin->id,'action'=>'grant']);
        $this->post($path,['action'=>'extend','days'=>7,'reason'=>'QA extension','confirmation'=>1])->assertRedirect($path);
        $this->post($path,['action'=>'revoke','reason'=>'QA complete','confirmation'=>1])->assertRedirect($path);
        $this->assertNull($u->fresh()->premium_until);$this->assertDatabaseCount('membership_changes',3);
    }
    public function test_rename_preserves_bytes_and_enforces_owner(): void {
        config(['apon.care_pilot'=>true]);$owner=$this->member();$h=$this->bearer($owner);$file=base64_encode('%PDF-1.4 sample');
        $id=$this->postJson('/api/v1/care/documents',['label'=>'Old title','mime'=>'application/pdf','content'=>$file,'fictional'=>true],$h)->assertCreated()->json('id');
        $cipher=DB::table('care_documents')->where('id',$id)->value('ciphertext');$path='/api/v1/care/documents/'.$id;
        $this->patchJson($path,['label'=>'Blood test sample','category'=>'blood_test','doctor'=>'Sample doctor','document_date'=>'2026-12-12','fictional'=>true],$h)->assertNoContent();
        $this->assertSame($cipher,DB::table('care_documents')->where('id',$id)->value('ciphertext'));
        $this->assertStringNotContainsString('Sample doctor',DB::table('care_documents')->where('id',$id)->value('metadata_cipher'));
        $this->getJson('/api/v1/care/documents',$h)->assertOk()->assertJsonPath('items.0.label','Blood test sample')->assertJsonPath('items.0.metadata.category','blood_test');
        $this->getJson($path,$h)->assertOk()->assertJsonPath('content',$file);
        $this->app['auth']->forgetGuards();
        $this->patchJson($path,['label'=>'Not owner','fictional'=>true],$this->bearer($this->member()))->assertNotFound();
    }
    public function test_appointment_update_and_profile_use_only_own_account(): void {
        config(['apon.care_pilot'=>true]);$u=$this->member();$h=$this->bearer($u);
        $entry=['kind'=>'appointment','title'=>'Sample visit','scheduled_at'=>'2026-12-20T09:00:00+00:00','fictional'=>true];
        $id=$this->postJson('/api/v1/care/entries',$entry,$h)->assertCreated()->json('item.id');
        $this->patchJson('/api/v1/care/entries/'.$id,array_replace($entry,['status'=>'completed','hospital'=>'Sample hospital']),$h)->assertNoContent();
        $this->getJson('/api/v1/care/entries?kind=appointment',$h)->assertJsonPath('items.0.data.status','completed');
        $this->patchJson('/api/v1/me',['name'=>'Sample tester','district'=>'Dhaka','area'=>'Mirpur','mobile'=>'TEST','fictional'=>true,'is_admin'=>true],$h)->assertOk()->assertJsonPath('account.profile.area','Mirpur');
        $this->assertFalse($u->fresh()->is_admin);
        $this->assertStringNotContainsString('Mirpur',$u->fresh()->care_profile_cipher);
    }
    public function test_nearby_api_returns_only_approved_coordinates(): void {
        config(['apon.care_pilot'=>true]);$ids=[];
        foreach([[23.8,90.4,true],[24.2,90.4,true],[23.801,90.4,false]] as [$lat,$lng,$approved]){
            $p=User::factory()->create();$p->is_partner=true;$p->save();$ids[]=DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$p->id,'name'=>'Sample shop','area'=>'Sample','licence_reference'=>'TEST','latitude'=>$lat,'longitude'=>$lng,'approved'=>$approved]);
        }
        $this->getJson('/api/v1/pharmacy/partners?latitude=23.8&longitude=90.4&page=1',$this->bearer($this->member(false)))->assertOk()->assertJsonCount(2,'items')->assertJsonPath('items.0.id',$ids[0]);
    }
}
