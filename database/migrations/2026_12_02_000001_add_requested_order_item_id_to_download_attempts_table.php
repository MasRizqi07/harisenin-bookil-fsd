<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('download_attempts', function (Blueprint $table): void {
            $table->unsignedBigInteger('requested_order_item_id')->nullable();
            $table->index('requested_order_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('download_attempts', function (Blueprint $table): void {
            $table->dropIndex(['requested_order_item_id']);
            $table->dropColumn('requested_order_item_id');
        });
    }
};
