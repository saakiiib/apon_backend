<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class AponCarePilotTest extends TestCase {
    use RefreshDatabase;
    private function enable(): void {config(['apon.care_pilot'=>true]);}
    private function consumer(bool $premium=false): User {$u=User::factory()->create(); if($premium){$u->premium_until=now()->addDay();$u->save();} return $u;}
    private function profile(): array {return ['kind'=>'profile','name'=>'Fictional patient','relationship'=>'self','fictional'=>true];}
    private function partner(): array {$u=User::factory()->create();$u->is_partner=true;$u->save();$id=DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$u->id,'name'=>'Fictional pharmacy','area'=>'Test area','licence_reference'=>'TEST','approved'=>true]);return [$u,$id];}
    public function test_pilot_disabled_by_default():void {config(['apon.care_pilot'=>false]);Sanctum::actingAs($this->consumer(true),['mobile']);$this->getJson('/api/v1/care/entries?kind=profile')->assertForbidden();}
    public function test_basic_cannot_write_premium_records():void {$this->enable();Sanctum::actingAs($this->consumer(),['mobile']);$this->postJson('/api/v1/care/entries',$this->profile())->assertForbidden();}
    public function test_encrypted_records_owner_isolation_and_downgrade():void {
        $this->enable();$u=$this->consumer(true);Sanctum::actingAs($u,['mobile']);$id=$this->postJson('/api/v1/care/entries',$this->profile())->assertCreated()->json('item.id');
        $this->assertStringNotContainsString('Fictional patient',DB::table('care_entries')->where('id',$id)->value('payload'));
        Sanctum::actingAs($this->consumer(true),['mobile']);$this->getJson('/api/v1/care/entries?kind=profile')->assertJsonCount(0,'items');$this->deleteJson('/api/v1/care/entries/'.$id)->assertNotFound();
        $u->premium_until=now()->subMinute();$u->save();Sanctum::actingAs($u,['mobile']);$this->getJson('/api/v1/care/entries?kind=profile')->assertOk()->assertJsonPath('items.0.data.name','Fictional patient');$this->postJson('/api/v1/care/entries',$this->profile())->assertForbidden();$this->deleteJson('/api/v1/care/entries/'.$id)->assertNoContent();
    }
    public function test_document_download_owner_only_and_quota_validation():void {
        $this->enable();$u=$this->consumer(true);Sanctum::actingAs($u,['mobile']);$file=['label'=>'Test PDF','mime'=>'application/pdf','content'=>base64_encode('%PDF-1.4 fictional test fixture'),'fictional'=>true];$id=$this->postJson('/api/v1/care/documents',$file)->assertCreated()->json('id');$this->assertStringNotContainsString('fictional test fixture',DB::table('care_documents')->where('id',$id)->value('ciphertext'));
        $this->postJson('/api/v1/care/documents',array_replace($file,['mime'=>'image/png']))->assertUnprocessable();Sanctum::actingAs($this->consumer(true),['mobile']);$this->getJson('/api/v1/care/documents/'.$id)->assertNotFound();$this->deleteJson('/api/v1/care/documents/'.$id)->assertNotFound();$u->premium_until=null;$u->save();Sanctum::actingAs($u,['mobile']);$this->getJson('/api/v1/care/documents/'.$id)->assertOk()->assertJsonPath('content',$file['content']);$this->deleteJson('/api/v1/care/documents/'.$id)->assertNoContent();
    }
    public function test_partner_isolation_and_quote_state_machine():void {
        $this->enable();[$operator,$partner]=$this->partner();[$other,$otherId]=$this->partner();$u=$this->consumer();Sanctum::actingAs($u,['mobile']);$id=$this->postJson('/api/v1/pharmacy/requests',['partner_id'=>$partner,'description'=>'Fictional item','fictional'=>true])->assertCreated()->json('id');
        $this->postJson('/api/v1/pharmacy/requests/'.$id.'/action',['action'=>'confirm','expected_quote_paisa'=>100])->assertConflict();
        $this->actingAs($other,'web')->post('/partner/requests/'.$id,['action'=>'review'])->assertNotFound();
        $this->actingAs($operator,'web')->post('/partner/requests/'.$id,['action'=>'quote','quote_paisa'=>100])->assertConflict();
        $this->post('/partner/requests/'.$id,['action'=>'review'])->assertRedirect();$this->post('/partner/requests/'.$id,['action'=>'quote','quote_paisa'=>100])->assertRedirect();
        Sanctum::actingAs($u,['mobile']);$this->postJson('/api/v1/pharmacy/requests/'.$id.'/action',['action'=>'confirm','expected_quote_paisa'=>99])->assertConflict();$this->postJson('/api/v1/pharmacy/requests/'.$id.'/action',['action'=>'confirm','expected_quote_paisa'=>100])->assertNoContent();
        $this->actingAs($operator,'web')->post('/partner/requests/'.$id,['action'=>'simulate_complete'])->assertRedirect();$this->assertDatabaseHas('refill_requests',['id'=>$id,'status'=>'simulated_complete']);
    }
    public function test_basic_can_browse_only_approved_pharmacies():void {
        $this->enable(); [, $approved]=$this->partner(); [, $suspended]=$this->partner();
        DB::table('pharmacy_partners')->where('id',$suspended)->update(['approved'=>false]);
        Sanctum::actingAs($this->consumer(),['mobile']);
        $this->getJson('/api/v1/pharmacy/partners')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$approved)->assertJsonMissingPath('items.0.licence_reference');
        $this->postJson('/api/v1/pharmacy/requests',['partner_id'=>$suspended,'description'=>'Fictional request','fictional'=>true])->assertUnprocessable();
    }
    public function test_extended_readings_validate_units_and_entitlement():void {
        $this->enable(); $reading=['kind'=>'reading','type'=>'heart_rate','value'=>72,'unit'=>'bpm','recorded_at'=>'2026-12-12T12:00:00+00:00','fictional'=>true];
        Sanctum::actingAs($this->consumer(),['mobile']); $this->postJson('/api/v1/care/entries',$reading)->assertForbidden();
        Sanctum::actingAs($this->consumer(true),['mobile']); $this->postJson('/api/v1/care/entries',$reading)->assertCreated()->assertJsonPath('item.data.unit','bpm');
        $this->postJson('/api/v1/care/entries',array_replace($reading,['unit'=>'kg']))->assertUnprocessable();
        $this->postJson('/api/v1/care/entries',array_replace($reading,['type'=>'oxygen_saturation','unit'=>'percent','value'=>101]))->assertUnprocessable();
    }
    public function test_partner_cannot_access_consumer_api():void {$this->enable();[$u,$id]=$this->partner();Sanctum::actingAs($u,['mobile']);$this->getJson('/api/v1/care/documents')->assertForbidden();$this->getJson('/api/v1/me')->assertForbidden();}
}
