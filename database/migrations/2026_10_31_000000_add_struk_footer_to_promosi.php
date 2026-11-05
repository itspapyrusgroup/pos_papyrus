<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_promosi', function (Blueprint $table) {
            $table->text('struk_footer')->nullable();
        });
        Schema::table('diskon_otomatis', function (Blueprint $table) {
            $table->text('struk_footer')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('voucher_promosi', fn (Blueprint $table) => $table->dropColumn('struk_footer'));
        Schema::table('diskon_otomatis', fn (Blueprint $table) => $table->dropColumn('struk_footer'));
    }
};
