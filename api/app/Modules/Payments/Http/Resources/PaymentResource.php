<?php

namespace App\Modules\Payments\Http\Resources;

use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment as clients see it (wrapped in `data`, spec §5). Mirrored by the
 * `Payment` type in packages/shared. The idempotency key is not exposed.
 * `events` (timeline) and `merchant` appear only when loaded.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'merchant_id' => $this->merchant_id,
            'merchant' => $this->whenLoaded('merchant', fn () => [
                'id' => $this->merchant->id,
                'business_name' => $this->merchant->business_name,
            ]),
            'reference' => $this->reference,
            'description' => $this->description,
            'amount' => $this->amount,
            'payer_phone' => $this->payer_phone,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
            'is_terminal' => $this->status->isTerminal(),
            'checkout_request_id' => $this->checkout_request_id,
            'mpesa_receipt' => $this->mpesa_receipt,
            'result_code' => $this->result_code,
            'failure_reason' => $this->failure_reason,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn (PaymentEvent $e) => [
                'id' => $e->id,
                'from_status' => $e->from_status?->value,
                'to_status' => $e->to_status->value,
                'source' => $e->source->value,
                'payload' => $e->payload,
                'created_at' => $e->created_at?->toIso8601String(),
            ])),
        ];
    }
}
