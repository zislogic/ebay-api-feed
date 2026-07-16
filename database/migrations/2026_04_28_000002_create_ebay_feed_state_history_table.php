<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ebay_feed_state_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('feed_id');
            $table->string('status');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('feed_id')->references('id')->on('ebay_feeds')->cascadeOnDelete();
            $table->index('feed_id', 'BY_FEED_ID');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_feed_state_history');
    }
};
