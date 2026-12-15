<?php

declare(strict_types=1);

namespace App\Actions\Sync;

use App\Actions\Orders\RefundOrder;
use App\Actions\Orders\SaveOrder;
use App\Actions\Orders\VoidOrder;
use App\Actions\Payments\RecordPayment;
use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Actions\Shifts\RecordCashMovement;
use App\Data\Pos\ApprovalInput;
use App\Data\Pos\OrderInput;
use App\Data\Pos\PaymentInput;
use App\Data\Pos\RefundInput;
use App\Enums\CashMovementType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Requests\Api\V1\CashMovementRequest;
use App\Http\Requests\Api\V1\CloseShiftRequest;
use App\Http\Requests\Api\V1\OpenShiftRequest;
use App\Http\Requests\Api\V1\VoidOrderRequest;
use App\Http\Resources\Api\V1\CashMovementResource;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Http\Resources\Api\V1\RefundResource;
use App\Http\Resources\Api\V1\ShiftResource;
use App\Models\Order;
use App\Models\Shift;
use App\Models\SyncError;
use App\Services\Pos\PosContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replays operations the POS queued while offline, in order. Each operation
 * runs on its own (one failure does not undo the others) through the same
 * actions as the online endpoints, so ids keep everything idempotent: a batch
 * can be sent again safely. Returns one result per operation.
 */
final readonly class RunSyncBatch
{
    public const array OPERATIONS = [
        'order.save', 'order.void', 'payment.create', 'refund.create',
        'shift.open', 'shift.close', 'cash_movement.create',
    ];

    public function __construct(
        private SaveOrder $saveOrder,
        private VoidOrder $voidOrder,
        private RecordPayment $recordPayment,
        private RefundOrder $refundOrder,
        private OpenShift $openShift,
        private CloseShift $closeShift,
        private RecordCashMovement $recordCashMovement,
    ) {}

    /**
     * @param  list<array{op: string, order_id?: string|null, shift_id?: string|null, data?: array<string, mixed>|null}>  $operations
     * @return list<array<string, mixed>>
     */
    public function handle(PosContext $context, array $operations, Request $request): array
    {
        $results = [];

        foreach ($operations as $index => $operation) {
            $result = ['index' => $index, 'op' => $operation['op']];

            try {
                [$status, $data] = $this->run($context, $operation, $request);
                $results[] = $result + ['status' => $status, 'data' => $data];
            } catch (ValidationException $e) {
                $results[] = $result + $this->error(ErrorCode::ValidationFailed, 422, $e->getMessage(), $e->errors());
            } catch (ApiException $e) {
                $results[] = $result + $this->error($e->errorCode, $e->httpStatus(), $e->userMessage(), $e->errors);
            } catch (ModelNotFoundException) {
                $results[] = $result + $this->error(ErrorCode::NotFound, 404, __('errors.not_found'));
            } catch (Throwable $e) {
                report($e);
                $results[] = $result + $this->error(ErrorCode::ServerError, 500, __('errors.server_error'));
            }
        }

        $this->recordErrors($context, $operations, $results);

        return $results;
    }

    /**
     * Refused operations are kept for support (Admin-Client "Sync errors").
     * Never stops the sync: a failure to record is only reported.
     *
     * @param  list<array{op: string, order_id?: string|null, shift_id?: string|null, data?: array<string, mixed>|null}>  $operations
     * @param  list<array<string, mixed>>  $results
     */
    private function recordErrors(PosContext $context, array $operations, array $results): void
    {
        foreach ($results as $result) {
            if (! isset($result['code'])) {
                continue;
            }

            $operation = $operations[$result['index']];

            try {
                SyncError::query()->create([
                    'device_id' => $context->device->id,
                    'op' => Str::limit((string) $operation['op'], 32, ''),
                    'ref' => Str::limit((string) ($operation['order_id'] ?? $operation['shift_id'] ?? ''), 64, '') ?: null,
                    'code' => (string) $result['code'],
                    'message' => Str::limit((string) ($result['message'] ?? ''), 500, ''),
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @param  array{op: string, order_id?: string|null, shift_id?: string|null, data?: array<string, mixed>|null}  $operation
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function run(PosContext $context, array $operation, Request $request): array
    {
        $data = $operation['data'] ?? [];

        switch ($operation['op']) {
            case 'order.save':
                $saved = $this->saveOrder->handle($context, OrderInput::fromArray($this->validate($data, OrderInput::rules())));

                return [$saved->created ? 201 : 200, (new OrderResource($saved->order))->resolve($request)];

            case 'order.void':
                $valid = $this->validate($data, VoidOrderRequest::rulesFor());
                $order = $this->voidOrder->handle(
                    $context,
                    $this->order($context, $operation),
                    (string) $valid['reason'],
                    ApprovalInput::fromArray(is_array($valid['approval'] ?? null) ? $valid['approval'] : null),
                );

                return [200, (new OrderResource($order->load(['items.modifiers', 'payments'])))->resolve($request)];

            case 'payment.create':
                $saved = $this->recordPayment->handle(
                    $context,
                    $this->order($context, $operation),
                    PaymentInput::fromArray($this->validate($data, PaymentInput::rules())),
                );

                return [$saved->created ? 201 : 200, (new PaymentResource($saved->payment->load('order')))->resolve($request)];

            case 'refund.create':
                $refund = $this->refundOrder->handle(
                    $context,
                    $this->order($context, $operation),
                    RefundInput::fromArray($this->validate($data, RefundInput::rules())),
                );

                return [$refund->wasRecentlyCreated ? 201 : 200, (new RefundResource($refund))->resolve($request)];

            case 'shift.open':
                $valid = $this->validate($data, OpenShiftRequest::rulesFor());
                $shift = $this->openShift->handle(
                    $context,
                    (string) $valid['id'],
                    (int) $valid['opening_cash_usd_cents'],
                    (int) $valid['opening_cash_khr'],
                    isset($valid['opened_at']) ? CarbonImmutable::parse((string) $valid['opened_at'])->utc() : null,
                );

                return [$shift->wasRecentlyCreated ? 201 : 200, (new ShiftResource($shift))->resolve($request)];

            case 'shift.close':
                $valid = $this->validate($data, CloseShiftRequest::rulesFor());
                $shift = $this->closeShift->handle(
                    $context,
                    $this->shift($context, $operation),
                    (int) $valid['counted_cash_usd_cents'],
                    (int) $valid['counted_cash_khr'],
                    isset($valid['variance_note']) ? (string) $valid['variance_note'] : null,
                );

                return [200, (new ShiftResource($shift))->resolve($request)];

            case 'cash_movement.create':
                $valid = $this->validate($data, CashMovementRequest::rulesFor());
                $movement = $this->recordCashMovement->handle(
                    $context,
                    $this->shift($context, $operation),
                    (string) $valid['id'],
                    CashMovementType::from((string) $valid['type']),
                    (int) $valid['amount_usd_cents'],
                    (int) $valid['amount_khr'],
                    (string) $valid['reason'],
                );

                return [$movement->wasRecentlyCreated ? 201 : 200, (new CashMovementResource($movement))->resolve($request)];
        }

        throw new ApiException(ErrorCode::ValidationFailed, errors: ['op' => ['Unknown operation.']]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validate(array $data, array $rules): array
    {
        return Validator::make($data, $rules)->validate();
    }

    /** @param  array{order_id?: string|null}  $operation */
    private function order(PosContext $context, array $operation): Order
    {
        $order = $this->isUuid($operation['order_id'] ?? null) ? Order::query()->find($operation['order_id']) : null;

        if ($order === null || $order->branch_id !== $context->branch->id) {
            throw new ApiException(ErrorCode::NotFound);
        }

        return $order;
    }

    /** @param  array{shift_id?: string|null}  $operation */
    private function shift(PosContext $context, array $operation): Shift
    {
        $shift = $this->isUuid($operation['shift_id'] ?? null) ? Shift::query()->find($operation['shift_id']) : null;

        if ($shift === null || $shift->device_id !== $context->device->id) {
            throw new ApiException(ErrorCode::NotFound);
        }

        return $shift;
    }

    private function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * @param  array<string, mixed>  $errors
     * @return array<string, mixed>
     */
    private function error(ErrorCode $code, int $status, string $message, array $errors = []): array
    {
        return ['status' => $status, 'code' => $code->value, 'message' => $message, 'errors' => $errors === [] ? (object) [] : $errors];
    }
}
