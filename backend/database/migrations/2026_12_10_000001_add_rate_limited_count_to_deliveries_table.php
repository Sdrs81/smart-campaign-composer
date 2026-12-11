<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            // 429 answers. A refusal is not an attempt, so they are counted here and `attempts` stays put.
            $table->unsignedSmallInteger('rate_limited_count')->default(0)->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropColumn('rate_limited_count');
        });
    }
};
