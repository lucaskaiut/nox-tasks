<?php

use App\Modules\Ai\Providers\AiServiceProvider;
use App\Modules\Billing\Providers\BillingServiceProvider;
use App\Modules\Notification\Providers\NotificationServiceProvider;
use App\Modules\Tenant\Providers\TenantServiceProvider;
use App\Modules\Webhook\Providers\WebhookServiceProvider;
use App\Modules\Workspace\Providers\WorkspaceServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AiServiceProvider::class,
    BillingServiceProvider::class,
    NotificationServiceProvider::class,
    TenantServiceProvider::class,
    WebhookServiceProvider::class,
    WorkspaceServiceProvider::class,
];
