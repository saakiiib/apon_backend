<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users',function(Blueprint $t){$t->string('admin_role',32)->nullable();$t->unsignedInteger('admin_session_version')->default(0);});
        Schema::create('ops_tickets',function(Blueprint $t){$t->id();$t->string('category',32);$t->string('priority',12);$t->string('state',16)->default('open');$t->text('summary');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->index(['state','id']);});
        Schema::create('ops_content',function(Blueprint $t){$t->id();$t->string('slot',32)->unique();$t->text('draft');$t->text('published')->nullable();$t->timestamp('published_at')->nullable();$t->timestamps();});
        Schema::create('ops_settings',function(Blueprint $t){$t->id();$t->string('key',64)->unique();$t->string('value',255);$t->timestamps();});
        Schema::create('ops_test_ledger',function(Blueprint $t){$t->id();$t->string('reference',64)->unique();$t->string('kind',24);$t->unsignedInteger('amount_paisa');$t->string('state',12)->default('recorded');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->index(['state','kind']);});
        Schema::create('ops_health_checks',function(Blueprint $t){$t->id();$t->boolean('database_ok');$t->boolean('storage_writable');$t->unsignedInteger('database_ms')->nullable();$t->unsignedInteger('failed_jobs')->nullable();$t->timestamp('created_at')->index();});
        Schema::create('ops_backup_checks',function(Blueprint $t){$t->id();$t->string('kind',24);$t->string('reference',100);$t->timestamp('performed_at');$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('created_at');});
    }
    public function down(): void {
        foreach(['ops_backup_checks','ops_health_checks','ops_test_ledger','ops_settings','ops_content','ops_tickets'] as $table) Schema::dropIfExists($table);
        Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['admin_role','admin_session_version']));
    }
};
