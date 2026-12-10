<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', function(Blueprint $t){$t->boolean('is_partner')->default(false); $t->timestamp('premium_until')->nullable();});
        Schema::create('care_entries', function(Blueprint $t){
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('kind',24); $t->text('payload'); $t->timestamps(); $t->index(['user_id','kind','id']);
        });
        Schema::create('care_documents', function(Blueprint $t){
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->text('label'); $t->string('mime',50); $t->unsignedInteger('size_bytes'); $t->longText('ciphertext'); $t->timestamps(); $t->index(['user_id','id']);
        });
        Schema::create('pharmacy_partners', function(Blueprint $t){
            $t->id(); $t->foreignId('operator_id')->unique()->constrained('users')->cascadeOnDelete(); $t->string('name',120); $t->string('area',120); $t->string('licence_reference',120); $t->boolean('approved')->default(false); $t->timestamps();
        });
        Schema::create('refill_requests', function(Blueprint $t){
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('pharmacy_partner_id')->constrained()->restrictOnDelete(); $t->text('request_cipher'); $t->string('status',24)->default('submitted'); $t->unsignedInteger('quote_paisa')->nullable(); $t->timestamps(); $t->index(['user_id','id']); $t->index(['pharmacy_partner_id','status']);
        });
    }
    public function down(): void {
        foreach(['refill_requests','pharmacy_partners','care_documents','care_entries'] as $table) Schema::dropIfExists($table);
        Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['is_partner','premium_until']));
    }
};
