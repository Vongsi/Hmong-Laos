<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The country each day's visitor came from (App\Support\IpCountry): its two-letter code, found on our own server from
 * the network address, which isn't kept. Empty for visits counted before, and where it isn't known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_visitors', function (Blueprint $table) {
            $table->char('country', 2)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('visit_visitors', function (Blueprint $table) {
            $table->dropColumn('country');
        });
    }
};
