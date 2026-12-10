<?php

namespace App\Providers;

use App\Support\TicketActivityFormatter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per request: cache nama kategori di formatter dipakai bersama
        // oleh semua baris riwayat (Blade @inject maupun TicketActivityResource di API)
        $this->app->scoped(TicketActivityFormatter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
