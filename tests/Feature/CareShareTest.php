<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class CareShareTest extends TestCase {
    use RefreshDatabase;
    public function test_sharing_is_off_by_default():void {
        config(['apon.care_pilot'=>true,'apon.share_pilot'=>false]);
        Sanctum::actingAs(User::factory()->create(),['mobile']);
        $this->getJson('/api/v1/care/shares')->assertForbidden();
    }
    public function test_single_reading_consent_scope_and_revocation():void {
        config(['apon.care_pilot'=>true,'apon.share_pilot'=>true]);
        $owner=User::factory()->create();$owner->premium_until=now()->addDay();$owner->save();
        $recipient=User::factory()->create();$stranger=User::factory()->create();
        $entry=DB::table('care_entries')->insertGetId(['user_id'=>$owner->id,'kind'=>'reading','payload'=>Crypt::encryptString(json_encode(['type'=>'weight','value'=>70,'unit'=>'kg']))]);
        Sanctum::actingAs($stranger,['mobile']);$this->postJson('/api/v1/care/shares',['entry_id'=>$entry,'fictional'=>true])->assertForbidden();
        Sanctum::actingAs($owner,['mobile']);$inv=$this->postJson('/api/v1/care/shares',['entry_id'=>$entry,'fictional'=>true])->assertCreated()->json();
        $this->assertDatabaseMissing('care_shares',['code_hash'=>$inv['code']]);
        $this->getJson('/api/v1/care/shares')->assertJsonMissing(['code'=>$inv['code']]);
        Sanctum::actingAs($recipient,['mobile']);$this->getJson('/api/v1/care/shares/'.$inv['id'])->assertNotFound();
        $this->postJson('/api/v1/care/shares/accept',['code'=>$inv['code'],'fictional'=>true])->assertOk();
        $this->getJson('/api/v1/care/shares/'.$inv['id'])->assertOk()->assertJsonPath('data.value',70);
        Sanctum::actingAs($stranger,['mobile']);$this->getJson('/api/v1/care/shares/'.$inv['id'])->assertNotFound();
        $this->postJson('/api/v1/care/shares/accept',['code'=>$inv['code'],'fictional'=>true])->assertNotFound();
        Sanctum::actingAs($owner,['mobile']);$this->deleteJson('/api/v1/care/shares/'.$inv['id'])->assertNoContent();
        Sanctum::actingAs($recipient,['mobile']);$this->getJson('/api/v1/care/shares/'.$inv['id'])->assertNotFound();
    }
}
