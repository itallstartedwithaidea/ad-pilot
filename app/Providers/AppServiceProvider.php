<?php

namespace App\Providers;

use App\Domain\AI\AIManager;
use App\Domain\AI\Contracts\AIManagerInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AIManagerInterface::class, function () {
            return AIManager::make();
        });

        $this->app->alias(AIManagerInterface::class, AIManager::class);
    }

    public function boot(): void
    {
        //
    }
}
