<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('care_shares',function(Blueprint $t){
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('entry_id')->constrained('care_entries')->cascadeOnDelete();
            $t->foreignId('recipient_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('code_hash',64)->unique();
            $t->timestamp('invite_expires_at');
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['owner_id','id']); $t->index(['recipient_id','id']);
        });
    }
    public function down(): void {Schema::dropIfExists('care_shares');}
};
