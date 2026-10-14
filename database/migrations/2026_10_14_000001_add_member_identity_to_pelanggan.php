<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->uuid('member_id')->nullable()->unique();
            $table->string('member_code', 40)->nullable()->unique();
            $table->string('phone_number', 20)->nullable()->unique();
            $table->boolean('phone_verified')->default(false);
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 1)->nullable();
            $table->string('membership_status', 12)->default('active')->index();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->dropUnique(['member_id']);
            $table->dropUnique(['member_code']);
            $table->dropUnique(['phone_number']);
            $table->dropIndex(['membership_status']);
            $table->dropSoftDeletes();
            $table->dropColumn(['member_id', 'member_code', 'phone_number', 'phone_verified', 'date_of_birth', 'gender', 'membership_status']);
        });
    }
};
