<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adoptions', function (Blueprint $table): void {
            $table->uuid('checkout_request_id')->nullable();
            $table->unique(['user_id', 'checkout_request_id']);
        });
    }

    public function down(): void
    {
        Schema::table('adoptions', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'checkout_request_id']);
            $table->dropColumn('checkout_request_id');
        });
    }
};
