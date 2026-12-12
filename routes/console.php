<?php
use Illuminate\Support\Facades\Artisan;
use App\Models\User;
Artisan::command('apon:create-account {email} {--admin} {--partner}', function(){
    if ($this->option('admin') && $this->option('partner')) { $this->error('Choose one role'); return 1; }
    if ($this->option('partner') && !\App\Support\Pilot::enabled()) { $this->error('Pilot disabled'); return 1; }
    $email=strtolower(trim($this->argument('email')));
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || User::where('email',$email)->exists()) { $this->error('Invalid or existing email'); return 1; }
    $name=$this->ask('Name'); $password=$this->secret('Password (minimum 12 characters)');
    if (!$name || mb_strlen($name)>100 || strlen($password??'')<12 || strlen($password)>72) { $this->error('Invalid name or password'); return 1; }
    $u=new User(['name'=>$name,'email'=>$email,'password'=>$password]); $u->is_admin=(bool)$this->option('admin'); $u->is_partner=(bool)$this->option('partner'); $u->save();
    $this->info('Account created. No password displayed.'); return 0;
});
Artisan::command('apon:prune-tokens', function(){ $this->info('Expired tokens: '.\Laravel\Sanctum\PersonalAccessToken::where('expires_at','<',now())->delete()); });

Artisan::command('healthos:ops-check', function(){
    try { $id=\App\Support\Operations::check(); $this->info('Local check recorded #'.$id); return 0; }
    catch (\Throwable $e) { $this->error('Local diagnostic failed. Check database connectivity and migration state securely.'); return 1; }
});
Artisan::command('healthos:prune-checks', function(){
    $count=\Illuminate\Support\Facades\DB::table('ops_health_checks')->where('created_at','<',now()->subDays(30))->delete();
    $this->info('Removed '.$count.' diagnostic snapshots older than 30 days.');
});
\Illuminate\Support\Facades\Schedule::command('healthos:ops-check')->everyFiveMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('healthos:prune-checks')->daily()->withoutOverlapping();
Artisan::command('healthos:ops-status', function(){
    try {
        $last=\Illuminate\Support\Facades\DB::table('ops_health_checks')->orderByDesc('id')->first();
        if(!$last || \Illuminate\Support\Carbon::parse($last->created_at)->lt(now()->subMinutes(15)) || !$last->database_ok || !$last->storage_writable || $last->failed_jobs===null || $last->failed_jobs>0) {
            $this->error('Operational check requires attention. Review protected monitoring workspace.'); return 1;
        }
        $this->info('Recent local diagnostic has no flagged conditions. This does not verify service uptime.');return 0;
    } catch (\Throwable $e) {$this->error('Unable to read operational diagnostic.');return 1;}
});
