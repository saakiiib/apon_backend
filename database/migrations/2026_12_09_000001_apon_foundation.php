<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', fn(Blueprint $t) => $t->boolean('is_admin')->default(false));
        Schema::create('medicine_catalogue', function(Blueprint $t){
            $t->id(); $t->string('name',150); $t->string('generic_name',150)->nullable();
            $t->string('strength',80)->nullable(); $t->string('manufacturer',150)->nullable();
            $t->string('source_reference',255); $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->index(['verified_at','name']);
        });
        Schema::create('platform_audit_events', function(Blueprint $t){
            $t->id(); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',80); $t->string('subject_type',50); $t->unsignedBigInteger('subject_id')->nullable(); $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('platform_audit_events'); Schema::dropIfExists('medicine_catalogue');
        Schema::table('users', fn(Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
