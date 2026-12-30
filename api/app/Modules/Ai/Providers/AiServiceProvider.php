<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Console\Commands\WarnExpiringAiCredentialsCommand;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([WarnExpiringAiCredentialsCommand::class]);
        }
    }
}
