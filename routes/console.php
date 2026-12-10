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
