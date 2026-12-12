<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use App\Support\ServiceAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
class CarePilotController extends Controller {
    private const KINDS=['profile','reading','appointment'];
    private function entry($row): array {return ['id'=>$row->id,'kind'=>$row->kind,'data'=>json_decode(Crypt::decryptString($row->payload),true,512,JSON_THROW_ON_ERROR),'created_at'=>$row->created_at];}
    public function index(Request $r) {
        $u=Pilot::consumer($r); $v=$r->validate(['kind'=>'required|in:profile,reading,appointment']);
        $rows=DB::table('care_entries')->where('user_id',$u->id)->where('kind',$v['kind'])->orderByDesc('id')->limit(250)->get();
        return Pilot::json(['items'=>$rows->map(fn($row)=>$this->entry($row))->all(),'premium_active'=>Pilot::premium($u)]);
    }
    public function create(Request $r) {
        $u=Pilot::consumer($r); $kind=$r->validate(['kind'=>'required|in:profile,reading,appointment','fictional'=>'required|accepted'])['kind'];
        $data=$this->validatedEntry($r,$kind);
        $row=DB::transaction(function() use($u,$kind,$data){
            $locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail(); ServiceAccess::require($kind,$locked);
            $count=DB::table('care_entries')->where('user_id',$u->id)->where('kind',$kind)->count();
            abort_if($count>=($kind==='profile'?5:250),422,'Staging entry limit reached.');
            $id=DB::table('care_entries')->insertGetId(['user_id'=>$u->id,'kind'=>$kind,'payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
            Pilot::audit($u,'care.created',$kind,$id); return DB::table('care_entries')->where('id',$id)->first();
        }); return Pilot::json(['item'=>$this->entry($row)],201);
    }
    private function validatedEntry(Request $r,string $kind): array {
        $rules=match($kind){
            'profile'=>['name'=>'required|string|max:80','relationship'=>'required|in:self,fictional_family'],
            'reading'=>['type'=>'required|in:blood_pressure,glucose,weight,heart_rate,temperature,oxygen_saturation,hba1c,cholesterol','value'=>'required|numeric|min:0.01|max:1000','secondary'=>'required_if:type,blood_pressure|prohibited_unless:type,blood_pressure|nullable|numeric|min:0.01|max:400','unit'=>'required|in:mmHg,mg/dL,mmol/L,kg,bpm,C,percent','recorded_at'=>'required|date_format:Y-m-d\TH:i:sP'],
            'appointment'=>['title'=>'required|string|max:120','scheduled_at'=>'required|date_format:Y-m-d\TH:i:sP','note'=>'nullable|string|max:500','doctor'=>'nullable|string|max:100','hospital'=>'nullable|string|max:120','status'=>'nullable|in:scheduled,completed,cancelled'],
        };
        $data=$r->validate($rules);
        if($kind==='reading') abort_unless(in_array($data['unit'],match($data['type']){'blood_pressure'=>['mmHg'],'glucose'=>['mg/dL','mmol/L'],'weight'=>['kg'],'heart_rate'=>['bpm'],'temperature'=>['C'],'oxygen_saturation','hba1c'=>['percent'],'cholesterol'=>['mg/dL','mmol/L']},true),422,'Unit does not match reading type.');
        if($kind==='reading' && in_array($data['type'],['oxygen_saturation','hba1c'],true)) abort_if($data['value']>100,422,'Percentage cannot exceed 100.');
        return $data;
    }
    public function updateEntry(Request $r,int $id) {
        $u=Pilot::consumer($r); $kind=$r->validate(['kind'=>'required|in:reading,appointment','fictional'=>'required|accepted'])['kind'];
        $data=$this->validatedEntry($r,$kind);
        DB::transaction(function() use($u,$kind,$data,$id){
            $locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $row=DB::table('care_entries')->where('user_id',$u->id)->where('kind',$kind)->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404);
            ServiceAccess::require($kind,$locked);
            // A changed reading is not the reading previously consented to share.
            if($kind==='reading') DB::table('care_shares')->where('owner_id',$u->id)->where('entry_id',$id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
            DB::table('care_entries')->where('id',$id)->where('user_id',$u->id)->update(['payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),'updated_at'=>now()]);
            Pilot::audit($u,'care.updated',$kind,$id);
        }); return response()->noContent();
    }
    public function delete(Request $r,int $id) {
        $u=Pilot::consumer($r); DB::transaction(function()use($u,$id){abort_unless(DB::table('care_entries')->where('user_id',$u->id)->where('id',$id)->delete(),404); Pilot::audit($u,'care.deleted','entry',$id);}); return response()->noContent();
    }
    private function metadataRules(): array {
        return ['category'=>'nullable|in:prescription,blood_test,xray,report,discharge,other', 'document_date'=>'nullable|date_format:Y-m-d', 'doctor'=>'nullable|string|max:100', 'hospital'=>'nullable|string|max:120', 'notes'=>'nullable|string|max:500'];
    }
    private function documentItem($d): array {
        $meta=$d->metadata_cipher ? json_decode(Crypt::decryptString($d->metadata_cipher),true,512,JSON_THROW_ON_ERROR) : [];
        return ['id'=>$d->id,'label'=>Crypt::decryptString($d->label),'mime'=>$d->mime,'size_bytes'=>$d->size_bytes,'created_at'=>$d->created_at,'metadata'=>$meta];
    }
    public function updateDocument(Request $r,int $id) {
        $u=Pilot::consumer($r); $v=$r->validate(['label'=>'required|string|max:100','fictional'=>'required|accepted']+$this->metadataRules());
        DB::transaction(function() use($u,$v,$id) {
            $locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $d=DB::table('care_documents')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first(); abort_unless($d,404);
            ServiceAccess::require('documents',$locked);
            $meta=$d->metadata_cipher ? json_decode(Crypt::decryptString($d->metadata_cipher),true,512,JSON_THROW_ON_ERROR) : [];
            if(!isset($meta['original_filename']) && !isset($meta['legacy_label'])) $meta['legacy_label']=Crypt::decryptString($d->label);
            $meta=array_replace($meta,array_intersect_key($v,$this->metadataRules()));
            DB::table('care_documents')->where('user_id',$u->id)->where('id',$id)->update(['label'=>Crypt::encryptString($v['label']),'metadata_cipher'=>Crypt::encryptString(json_encode($meta,JSON_THROW_ON_ERROR)),'updated_at'=>now()]);
            Pilot::audit($u,'document.updated','document',$id);
        }); return response()->noContent();
    }
    public function documents(Request $r) {
        $u=Pilot::consumer($r); $rows=DB::table('care_documents')->where('user_id',$u->id)->orderByDesc('id')->limit(50)->get(['id','label','mime','size_bytes','created_at','metadata_cipher']);
        return Pilot::json(['items'=>$rows->map(fn($d)=>$this->documentItem($d))->all()]);
    }
    public function upload(Request $r) {
        $u=Pilot::consumer($r); ServiceAccess::require('documents',$u); $v=$r->validate(['label'=>'required|string|max:100','mime'=>'required|in:application/pdf,image/png,image/jpeg','content'=>'required|string|max:2796204','fictional'=>'required|accepted']+$this->metadataRules()+['original_filename'=>'nullable|string|max:255']);
        $bytes=base64_decode($v['content'],true); abort_if($bytes===false || strlen($bytes)<8 || strlen($bytes)>2097152,422,'File must be 2 MiB or smaller.');
        $signature=match($v['mime']){'application/pdf'=>'%PDF-','image/png'=>"\x89PNG\r\n\x1a\n",'image/jpeg'=>"\xff\xd8\xff"}; abort_unless(str_starts_with($bytes,$signature),422,'Unexpected file signature.');
        $id=DB::transaction(function()use($u,$v,$bytes){
            $locked=User::whereKey($u->id)->lockForUpdate()->firstOrFail(); ServiceAccess::require('documents',$locked);
            $q=DB::table('care_documents')->where('user_id',$u->id); abort_if($q->count()>=50 || $q->sum('size_bytes')+strlen($bytes)>20*1024*1024,422,'Staging storage limit reached.');
            $id=DB::table('care_documents')->insertGetId(['user_id'=>$u->id,'label'=>Crypt::encryptString($v['label']),'mime'=>$v['mime'],'size_bytes'=>strlen($bytes),'ciphertext'=>Crypt::encryptString($bytes),'metadata_cipher'=>Crypt::encryptString(json_encode(array_intersect_key($v,$this->metadataRules()+['original_filename'=>true]),JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]); Pilot::audit($u,'document.created','document',$id); return $id;
        }); return Pilot::json(['id'=>$id],201);
    }
    public function download(Request $r,int $id) {
        $u=Pilot::consumer($r); $d=DB::table('care_documents')->where('user_id',$u->id)->where('id',$id)->first(); abort_unless($d,404);
        return Pilot::json(['label'=>Crypt::decryptString($d->label),'mime'=>$d->mime,'content'=>base64_encode(Crypt::decryptString($d->ciphertext))]);
    }
    public function removeDocument(Request $r,int $id) {
        $u=Pilot::consumer($r); DB::transaction(function()use($u,$id){abort_unless(DB::table('care_documents')->where('user_id',$u->id)->where('id',$id)->delete(),404); Pilot::audit($u,'document.deleted','document',$id);}); return response()->noContent();
    }
}
