<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ebay_feeds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('credential_id');
            $table->string('feed_type');
            $table->string('status')->default(FeedStatus::Queued->value);
            $table->string('marketplace_id')->nullable();
            $table->string('task_number')->nullable()->unique();
            $table->string('request_feed')->nullable();
            $table->boolean('uploaded')->default(false);
            $table->string('response_feed')->nullable();
            $table->boolean('processed')->default(false);
            $table->timestamps();

            $table->index(['credential_id', 'status'], 'BY_CREDENTIAL_STATUS');
            $table->index('feed_type', 'BY_FEED_TYPE');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_feeds');
    }
};
