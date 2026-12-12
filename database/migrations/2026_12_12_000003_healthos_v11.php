<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('care_documents', fn(Blueprint $t) => $t->text('metadata_cipher')->nullable());
        Schema::table('users', fn(Blueprint $t) => $t->text('care_profile_cipher')->nullable());
        Schema::table('pharmacy_partners', function(Blueprint $t) { $t->decimal('latitude',10,7)->nullable(); $t->decimal('longitude',10,7)->nullable(); $t->string('phone',40)->nullable(); $t->string('opening_hours',160)->nullable(); });
        Schema::create('membership_changes', function(Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',24); $t->timestamp('previous_until')->nullable();
            $t->timestamp('new_until')->nullable(); $t->string('reason',200); $t->timestamps();
            $t->index(['user_id','id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('membership_changes');
        Schema::table('pharmacy_partners', fn(Blueprint $t) => $t->dropColumn(['latitude','longitude','phone','opening_hours']));
        Schema::table('users', fn(Blueprint $t) => $t->dropColumn('care_profile_cipher'));
        Schema::table('care_documents', fn(Blueprint $t) => $t->dropColumn('metadata_cipher'));
    }
};
