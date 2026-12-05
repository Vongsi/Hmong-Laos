<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visit counts for the control panel (App\Support\Visits), counted on our own server: page views per page and day,
 * and each day's visitors as anonymous codes that can't be traced back to anyone (no cookies, no addresses kept).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_pages', function (Blueprint $table) {
            $table->date('day');
            $table->string('path', 255);
            $table->unsignedInteger('views')->default(0);
            $table->primary(['day', 'path']);
        });

        Schema::create('visit_visitors', function (Blueprint $table) {
            $table->date('day');
            $table->char('visitor', 64);
            $table->string('site', 8);
            $table->string('source', 100)->nullable();
            $table->primary(['day', 'visitor']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_visitors');
        Schema::dropIfExists('visit_pages');
    }
};
