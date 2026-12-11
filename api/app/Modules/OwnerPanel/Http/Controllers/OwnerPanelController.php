<?php

namespace App\Modules\OwnerPanel\Http\Controllers;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\OwnerPanel\Services\OwnerPanelService;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerPanelController extends ApiController
{
    public function __construct(
        private readonly OwnerPanelService $service,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user || $user->isClientUser() || (! $user->is_master && ! $user->hasRole(DefaultRole::ADMINISTRATOR->value))) {
            return response()->json([
                'success' => false,
                'message' => 'Acesso restrito ao fundador e administradores.',
            ], 403);
        }

        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:today,7d,30d'],
        ]);

        return $this->success(
            $this->service->build($user, $validated['period'] ?? '7d'),
        );
    }
}
