<?php
namespace App\Http\Controllers;
use App\Support\Pilot;
use App\Support\ServiceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
class RefillPilotController extends Controller {
    public function partners(Request $r) {
        ServiceAccess::require('pharmacy',Pilot::consumer($r));
        $v = $r->validate([
            'q'=>'nullable|string|max:100', 'district'=>'nullable|string|max:80',
            'area'=>'nullable|string|max:120','latitude'=>'nullable|required_with:longitude|numeric|between:-90,90','longitude'=>'nullable|required_with:latitude|numeric|between:-180,180', 'page'=>'nullable|integer|min:1|max:100000',
        ]);
        $query = DB::table('pharmacy_partners')->where('approved', true);
        // Bind all values. Escape wildcard syntax for literal substring matching.
        $pattern = static fn(string $value) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($value))).'%';
        if (trim($v['q'] ?? '') !== '') {
            $like = $pattern($v['q']);
            $query->where(function($q) use ($like) {
                $q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                  ->orWhereRaw("LOWER(area) LIKE ? ESCAPE '!'", [$like])
                  ->orWhereRaw("LOWER(district) LIKE ? ESCAPE '!'", [$like])
                  ->orWhereRaw("LOWER(public_address) LIKE ? ESCAPE '!'", [$like]);
            });
        }
        if (trim($v['district'] ?? '') !== '') {
            $query->whereRaw('LOWER(district) = ?', [mb_strtolower(trim($v['district']))]);
        }
        if (trim($v['area'] ?? '') !== '') {
            $query->whereRaw('LOWER(area) = ?', [mb_strtolower(trim($v['area']))]);
        }
        // Existing V7/V8 clients receive up to 100 items as before. V9 sends page.
        $columns = ['id','name','area','district','public_address','phone','opening_hours','latitude','longitude'];
        // Coordinate-based requests are optional; do not infer coordinates from addresses.
        if(isset($v['latitude'],$v['longitude'])) {
            $lat=deg2rad((float)$v['latitude']); $lng=deg2rad((float)$v['longitude']);
            $rows=$query->whereNotNull('latitude')->whereNotNull('longitude')->get($columns)->map(function($p)use($lat,$lng){
                $a=sin((deg2rad((float)$p->latitude)-$lat)/2)**2+cos($lat)*cos(deg2rad((float)$p->latitude))*sin((deg2rad((float)$p->longitude)-$lng)/2)**2;
                $p->distance_km=round(6371*2*asin(sqrt(max(0,min(1,$a)))),2);return $p;
            })->sortBy([['distance_km','asc'],['id','asc']])->values();
            $page=(int)($v['page']??1);return Pilot::json(['items'=>$rows->slice(($page-1)*25,25)->values(),'next_page'=>$rows->count()>$page*25?$page+1:null]);
        }
        $query->orderBy('name')->orderBy('id');
        if (!isset($v['page'])) return Pilot::json(['items'=>$query->limit(100)->get($columns)]);
        $page = (int)$v['page'];
        $rows = $query->offset(($page-1)*25)->limit(26)->get($columns);
        return Pilot::json(['items'=>$rows->take(25)->values(), 'next_page'=>$rows->count()>25 && $page<100000 ? $page+1 : null]);
    }
    public function locations(Request $r) {
        ServiceAccess::require('pharmacy',Pilot::consumer($r));
        $v = $r->validate(['district'=>'nullable|string|max:80']);
        $query = DB::table('pharmacy_partners')->where('approved',true);
        $districts = (clone $query)->whereNotNull('district')->where('district','<>','')->distinct()->orderBy('district')->limit(500)->pluck('district');
        if (trim($v['district'] ?? '') !== '') {
            $query->whereRaw('LOWER(district) = ?', [mb_strtolower(trim($v['district']))]);
        }
        $areas = $query->where('area','<>','')->distinct()->orderBy('area')->limit(500)->pluck('area');
        return Pilot::json(['districts'=>$districts, 'areas'=>$areas]);
    }
    public function index(Request $r) {$u=Pilot::consumer($r); $rows=DB::table('refill_requests')->where('user_id',$u->id)->orderByDesc('id')->limit(100)->get(); return Pilot::json(['items'=>$rows->map(fn($r)=>['id'=>$r->id,'partner_id'=>$r->pharmacy_partner_id,'description'=>Crypt::decryptString($r->request_cipher),'status'=>$r->status,'quote_paisa'=>$r->quote_paisa])->all()]);}
    public function create(Request $r) {
        $u=Pilot::consumer($r); $v=$r->validate(['partner_id'=>'required|integer','description'=>'required|string|max:300','fictional'=>'required|accepted']);
        $id=DB::transaction(function()use($u,$v){
            $locked=\App\Models\User::whereKey($u->id)->lockForUpdate()->firstOrFail(); ServiceAccess::require('quotations',$locked); ServiceAccess::require('pharmacy',$locked); abort_if(DB::table('refill_requests')->where('user_id',$u->id)->count()>=100,422);
            $p=DB::table('pharmacy_partners')->where('id',$v['partner_id'])->lockForUpdate()->first(); abort_unless($p && $p->approved,422);
            $id=DB::table('refill_requests')->insertGetId(['user_id'=>$u->id,'pharmacy_partner_id'=>$p->id,'request_cipher'=>Crypt::encryptString($v['description']),'status'=>'submitted','created_at'=>now(),'updated_at'=>now()]); Pilot::audit($u,'refill.submitted','refill',$id); return $id;
        }); return Pilot::json(['id'=>$id,'status'=>'submitted'],201);
    }
    public function action(Request $r,int $id) {
        $u=Pilot::consumer($r); $action=$r->validate(['action'=>'required|in:confirm,cancel','expected_quote_paisa'=>'exclude_unless:action,confirm|required|integer|min:1'])['action'];
        DB::transaction(function()use($u,$id,$action,$r){
            $row=DB::table('refill_requests')->where('id',$id)->where('user_id',$u->id)->lockForUpdate()->first(); abort_unless($row,404);
            if($action==='confirm'){ServiceAccess::require('quotations',$u); ServiceAccess::require('pharmacy',$u); abort_unless($row->status==='quoted' && (int)$row->quote_paisa===(int)$r->expected_quote_paisa && DB::table('pharmacy_partners')->where('id',$row->pharmacy_partner_id)->where('approved',true)->exists(),409); $next='confirmed';}
            else {abort_unless(in_array($row->status,['submitted','reviewed','quoted','confirmed'],true),409); $next='cancelled';}
            DB::table('refill_requests')->where('id',$id)->update(['status'=>$next,'updated_at'=>now()]); Pilot::audit($u,'refill.'.$next,'refill',$id);
        }); return response()->noContent();
    }
}
