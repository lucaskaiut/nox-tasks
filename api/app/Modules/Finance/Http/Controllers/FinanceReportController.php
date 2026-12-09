<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FinanceReportController extends ApiController
{
    public function __construct(private readonly FinanceReportService $service) {}

    public function cashFlow(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $startDate = $filters['start_date'] ?? Carbon::today()->startOfMonth()->toDateString();
        $endDate = $filters['end_date'] ?? Carbon::today()->endOfMonth()->toDateString();

        return $this->success($this->service->cashFlow($startDate, $endDate));
    }

    public function profitability(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'scope' => ['nullable', 'in:paid,all'],
        ]);

        return $this->success($this->service->profitability(
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['scope'] ?? 'paid',
        ));
    }
}
