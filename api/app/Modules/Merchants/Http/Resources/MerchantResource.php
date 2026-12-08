<?php

namespace App\Modules\Merchants\Http\Resources;

use App\Models\Merchant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The merchant summary returned with auth responses and /me.
 * Mirrored by the `Merchant` type in packages/shared. Phase 3 adds the
 * onboarding checklist on GET /merchant.
 *
 * @mixin Merchant
 */
class MerchantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'business_name' => $this->business_name,
            'registration_no' => $this->registration_no,
            'kra_pin' => $this->kra_pin,
            'entity_code' => $this->entity_code,
            'department' => $this->department,
            'status' => $this->status->value,
            'rejection_reason' => $this->rejection_reason,
            'shortcode' => $this->shortcode,
        ];
    }
}
