<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('pharmacy_partners', function (Blueprint $table) {
            $table->string('district', 80)->nullable();
            $table->string('public_address', 240)->nullable();
            $table->index(['approved', 'district'], 'pharmacy_approved_district_idx');
        });
    }
    public function down(): void {
        Schema::table('pharmacy_partners', function (Blueprint $table) {
            $table->dropIndex('pharmacy_approved_district_idx');
            $table->dropColumn(['district', 'public_address']);
        });
    }
};
