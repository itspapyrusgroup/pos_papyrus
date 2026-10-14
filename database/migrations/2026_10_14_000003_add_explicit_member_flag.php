<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('pelanggan', 'is_member')) {
            Schema::table('pelanggan', function (Blueprint $table) {
                $table->boolean('is_member')->default(false)->index();
            });
        }
        // Existing customer rows (including transaction-created rows) stay non-members.
    }

    public function down(): void
    {
        if (Schema::hasColumn('pelanggan', 'is_member')) {
            Schema::table('pelanggan', function (Blueprint $table) {
                $table->dropIndex(['is_member']);
                $table->dropColumn('is_member');
            });
        }
    }
};
