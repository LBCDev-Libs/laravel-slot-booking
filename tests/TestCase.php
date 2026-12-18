<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use LBCDev\SlotBooking\SlotBookingServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [SlotBookingServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('app.timezone', 'UTC');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Schema::create('courts', function (Blueprint $table) {
            $table->id();
            foreach (array_keys(config('slot-booking.defaults')) as $column) {
                $table->integer($column)->nullable();
            }
            $table->string('closed_date')->nullable();
            $table->timestamps();
        });

        Carbon::setTestNow(Carbon::parse('2025-01-06 07:00:00 UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}
