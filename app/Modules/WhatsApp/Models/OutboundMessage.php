<?php

namespace App\Modules\WhatsApp\Models;

use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A text message we sent through the portal, kept for conversation history
 * and delivery tracking.
 */
#[Table('whatsapp_outbound_messages')]
#[Fillable([
    'vendor_id',
    'inbound_event_id',
    'recipient_phone_number',
    'body',
    'whatsapp_message_id',
    'delivery_status',
    'failed_reason',
])]
class OutboundMessage extends Model
{
    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<InboundEvent, $this>
     */
    public function inboundEvent(): BelongsTo
    {
        return $this->belongsTo(InboundEvent::class);
    }
}
