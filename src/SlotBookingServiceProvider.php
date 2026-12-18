<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking;

use Illuminate\Support\ServiceProvider;

class SlotBookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/slot-booking.php', 'slot-booking');
        $this->app->singleton(SlotBooking::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadTranslationsFrom($root.'/lang', 'slot-booking');

        if (config('slot-booking.load_migrations')) {
            $this->loadMigrationsFrom($root.'/database/migrations');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([$root.'/config/slot-booking.php' => config_path('slot-booking.php')], 'slot-booking-config');
            $this->publishes([$root.'/database/migrations' => database_path('migrations')], 'slot-booking-migrations');
            $this->publishes([$root.'/lang' => lang_path('vendor/slot-booking')], 'slot-booking-translations');
        }
    }
}
