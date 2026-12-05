<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members' work experience and education, as many as they like of each (App\Support\Career): from My account, shown
 * on their profile. Lists of rows, which the control panel shows as tables (resources/blueprints/user.yaml).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('work_history')->nullable()->after('area');
            $table->json('education')->nullable()->after('work_history');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['work_history', 'education']);
        });
    }
};
