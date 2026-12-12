<?php
namespace App\Http\Middleware;
use App\Support\AdminAccess;
use Closure;
use Illuminate\Http\Request;
final class AdminPermission {
    public function handle(Request $r,Closure $next,string $permission) {
        abort_unless(AdminAccess::active($r->user()),403);
        if (AdminAccess::role($r->user())!=='super') abort_unless($r->session()->get('ops_admin_session_version') === (int)$r->user()->admin_session_version,403);
        abort_unless(AdminAccess::allows($r->user(),$permission),403);
        $response=$next($r);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
