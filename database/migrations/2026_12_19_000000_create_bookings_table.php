<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('slot-booking.table_names.bookings'), function (Blueprint $table) {
            $table->id();
            $table->morphs('bookable');
            $table->nullableMorphs('booker');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('status');
            $table->string('reference')->unique();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['bookable_type', 'bookable_id', 'starts_at', 'ends_at'], 'bookings_resource_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('slot-booking.table_names.bookings'));
    }
};
