<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Services\CrmFunnelReportService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class CrmReportController extends ApiController
{
    public function __construct(
        private readonly CrmFunnelReportService $funnelReportService,
    ) {}

    public function funnel(): JsonResponse
    {
        return $this->success($this->funnelReportService->generate());
    }
}
