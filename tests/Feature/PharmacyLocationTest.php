<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class PharmacyLocationTest extends TestCase {
    use RefreshDatabase;
    private function partner(string $name, string $district, string $area, bool $approved=true): int {
        $operator=User::factory()->create(['is_partner'=>true]);
        return DB::table('pharmacy_partners')->insertGetId(['operator_id'=>$operator->id,'name'=>$name,'district'=>$district,'area'=>$area,'public_address'=>'Fictional shop','approved'=>$approved,'licence_reference'=>'TEST']);
    }
    public function test_location_search_and_approved_only(): void {
        config(['apon.care_pilot'=>true]);
        $one=$this->partner('Test Alpha','Dhaka','Mirpur');
        $this->partner('Test Beta','Dhaka','Uttara');
        $this->partner('Test Other','Khulna','Mirpur');
        $this->partner('Test Hidden','Dhaka','Mirpur',false);
        $u=User::factory()->create();
        $this->withToken($u->createToken('test',['mobile'])->plainTextToken);
        $this->getJson('/api/v1/pharmacy/partners?district=Dhaka&area=Mirpur&page=1')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$one)->assertJsonPath('next_page',null)->assertJsonMissingPath('items.0.licence_reference');
        $this->getJson('/api/v1/pharmacy/locations?district=Dhaka')->assertOk()->assertJsonPath('areas.0','Mirpur')->assertJsonPath('areas.1','Uttara');
        $this->getJson('/api/v1/pharmacy/partners?q=Alpha&page=1')->assertOk()->assertJsonCount(1,'items');
        $this->getJson('/api/v1/pharmacy/partners?q=%25&page=1')->assertOk()->assertJsonCount(0,'items');
        $this->getJson('/api/v1/pharmacy/partners?page=0')->assertUnprocessable();
    }
    public function test_pagination_and_legacy_response(): void {
        config(['apon.care_pilot'=>true]);
        for($i=1;$i<=26;$i++) $this->partner(sprintf('Test %02d',$i),'Dhaka','Mirpur');
        $u=User::factory()->create();
        $this->withToken($u->createToken('test',['mobile'])->plainTextToken);
        $this->getJson('/api/v1/pharmacy/partners?page=1')->assertOk()->assertJsonCount(25,'items')->assertJsonPath('next_page',2);
        $this->getJson('/api/v1/pharmacy/partners?page=2')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('next_page',null);
        $this->getJson('/api/v1/pharmacy/partners')->assertOk()->assertJsonCount(26,'items');
    }
}
