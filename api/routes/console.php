<?php

use App\Modules\Ai\Console\Commands\WarnExpiringAiCredentialsCommand;
use App\Modules\Billing\Console\Commands\CheckInvoiceStatusCommand;
use App\Modules\Billing\Console\Commands\GenerateInvoicesCommand;
use App\Modules\Billing\Console\Commands\SuspendExpiredSubscriptionsCommand;
use App\Modules\Crm\Console\Commands\RescueSdrCommand;
use App\Modules\Crm\Console\Commands\SendFollowUpRemindersCommand;
use App\Modules\Crm\Console\Commands\SendSdrFollowUpsCommand;
use App\Modules\Crm\Console\Commands\SyncCrmWhatsAppCommand;
use App\Modules\Finance\Console\Commands\GenerateFinanceRecurrencesCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(GenerateInvoicesCommand::class)->hourly();
Schedule::command(CheckInvoiceStatusCommand::class)->everyFifteenMinutes();
Schedule::command(SuspendExpiredSubscriptionsCommand::class)->daily();
Schedule::command(GenerateFinanceRecurrencesCommand::class)->dailyAt('06:00');
Schedule::command(SendFollowUpRemindersCommand::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command(SyncCrmWhatsAppCommand::class)->everyTenMinutes()->withoutOverlapping();
Schedule::command(SendSdrFollowUpsCommand::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command(RescueSdrCommand::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command(WarnExpiringAiCredentialsCommand::class)->dailyAt('12:00');
