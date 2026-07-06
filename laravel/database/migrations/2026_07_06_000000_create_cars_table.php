<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cars', function (Blueprint $table) {
            $table->id();

            // Upsert key: `car_ids` from the feed. Unique + stable.
            $table->string('car_id')->unique();

            // VIN — informational only, never key on it.
            $table->string('vin')->nullable();

            $table->string('title')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('make')->nullable();
            $table->string('model')->nullable();

            $table->unsignedBigInteger('price')->nullable();      // target currency
            $table->unsignedBigInteger('price_krw')->nullable();  // KRW
            $table->unsignedInteger('mileage')->nullable();       // km, digits only

            $table->string('fuel')->nullable();
            $table->string('color')->nullable();
            $table->string('mission')->nullable();                // transmission

            $table->json('images')->nullable();                   // string[] of public URLs
            $table->string('inspection_image')->nullable();
            $table->json('markers')->nullable();                  // inspection damage, per-panel

            $table->string('auction_date')->nullable();
            $table->string('auction_name')->nullable();

            $table->timestamps();

            $table->index('auction_name');
            $table->index('year');
            $table->index(['make', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cars');
    }
};
