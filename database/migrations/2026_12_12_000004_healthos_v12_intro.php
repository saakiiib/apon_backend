<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::table('users',function(Blueprint $t){$t->boolean('intro_approved')->default(false);$t->timestamp('intro_claimed_at')->nullable();});}
    public function down(): void {Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['intro_approved','intro_claimed_at']));}
};
