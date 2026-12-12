<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable {
    use HasApiTokens, HasFactory, Notifiable;
    protected $fillable = ['name','email','password'];
    protected $hidden = ['password','remember_token','is_admin','is_partner','premium_until','admin_role','admin_session_version','care_profile_cipher','intro_approved','intro_claimed_at'];
    protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','is_admin'=>'boolean','is_partner'=>'boolean','premium_until'=>'datetime','intro_approved'=>'boolean','intro_claimed_at'=>'datetime']; }
}
