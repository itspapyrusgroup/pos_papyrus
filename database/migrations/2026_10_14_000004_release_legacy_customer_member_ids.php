<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // The already-applied first member migration assigned identities to all old
        // customer rows. Release only identities on non-members; transaction data stays intact.
        DB::table('pelanggan')->where('is_member', false)->update([
            'member_id' => null,
            'member_code' => null,
            'phone_number' => null,
            'phone_verified' => false,
        ]);
    }

    public function down(): void
    {
        // Intentionally irreversible: old customer rows are not members and their
        // generated identities were not business data.
    }
};
