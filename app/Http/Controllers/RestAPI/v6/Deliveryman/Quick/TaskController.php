<?php

namespace App\Http\Controllers\RestAPI\v6\Deliveryman\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Deliveryman\Rider\CodeRequest;
use App\Http\Requests\Deliveryman\Rider\LocationRequest;
use App\Http\Requests\Deliveryman\Rider\ProofRequest;
use App\Http\Resources\V6\Deliveryman\Quick\TaskResource;
use App\Models\RiderAssignment;
use App\Services\New\QuickDelivery\Rider\RiderAssignmentService;
use App\Services\New\QuickDelivery\Rider\RiderLocationService;
use App\Services\New\QuickDelivery\Rider\RiderTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends BaseApiController
{
    private const RELATIONS = ['order.details', 'orderMeta.quickStore.shop'];

    public function __construct(
        private readonly RiderAssignmentService $assignmentService,
        private readonly RiderTaskService $taskService,
        private readonly RiderLocationService $locationService,
    ) {}

    public function find(Request $request, int $taskId): JsonResponse
    {
        $task = $this->assignmentService->findForRider($taskId, $request->attributes->get('delivery_man')->id, self::RELATIONS);

        if ($task === null || $task->status === RiderAssignment::STATUS_OFFERED) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new TaskResource($task)]);
    }

    public function arrivedPickup(Request $request, int $taskId): JsonResponse
    {
        return $this->respond($this->taskService->arrivedAtPickup($taskId, $request->attributes->get('delivery_man')->id));
    }

    public function pickupConfirm(CodeRequest $request, int $taskId): JsonResponse
    {
        return $this->respond($this->taskService->confirmPickup($taskId, $request->attributes->get('delivery_man')->id, $request->input('code')));
    }

    public function location(LocationRequest $request, int $taskId): JsonResponse
    {
        $rider = $request->attributes->get('delivery_man');
        $task = $this->assignmentService->findForRider($taskId, $rider->id);

        if ($task === null || ! $task->isActive()) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $this->locationService->record($rider->id, $request->validated(), $task->id, $task->order_id);

        return $this->responseFormatter(config: config('response.data_updated'));
    }

    public function verifyDeliveryOtp(CodeRequest $request, int $taskId): JsonResponse
    {
        return $this->respond($this->taskService->verifyDeliveryOtp($request->attributes->get('delivery_man'), $taskId, $request->input('code')));
    }

    public function proof(ProofRequest $request, int $taskId): JsonResponse
    {
        return $this->respond($this->taskService->storeProof(
            $taskId,
            $request->attributes->get('delivery_man')->id,
            $request->file('image') ?? [],
            $request->input('failure_reason'),
        ));
    }

    private function respond(array $result): JsonResponse
    {
        if (! $result['status']) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => $result['reason'], 'message' => $this->reasonMessage($result['reason'])]],
            );
        }

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => new TaskResource($result['task']->load(self::RELATIONS))],
        );
    }

    private function reasonMessage(string $reason): string
    {
        return match ($reason) {
            RiderTaskService::REASON_NOT_FOUND => translate('Task not found'),
            RiderTaskService::REASON_WRONG_STATE => translate('This step is not available for the task in its current status'),
            RiderTaskService::REASON_NOT_ARRIVED => translate('Confirm your arrival at the store first'),
            RiderTaskService::REASON_NOT_READY => translate('The store has not marked the order ready yet'),
            RiderTaskService::REASON_INVALID_CODE => translate('The code is not correct'),
            RiderTaskService::REASON_SETTLEMENT_FAILED => translate('The delivery could not be completed. Please try again'),
            default => translate('Something went wrong'),
        };
    }
}
