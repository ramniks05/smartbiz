<?php

namespace App\Modules\WhatsApp\Models;

use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A raw event forwarded by the portal webhook. Stored before the vendor is
 * known, so it is not tenant-scoped; `vendor_id` is filled in by routing.
 * `message_dedupe_key` holds the WhatsApp message ID for incoming messages
 * only, so redeliveries are rejected while status updates may repeat it.
 */
#[Table('whatsapp_inbound_events')]
#[Fillable([
    'event_type',
    'whatsapp_message_id',
    'message_dedupe_key',
    'receiving_phone_number_id',
    'sender_phone_number',
    'sender_name',
    'portal_contact_uid',
    'replied_to_message_id',
    'body',
    'interactive_reply_id',
    'media',
    'delivery_status',
    'payload',
    'vendor_id',
    'order_id',
    'channel_type',
    'sender_role',
    'routing_outcome',
    'processed_at',
])]
class InboundEvent extends Model
{
    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * The order this message was about, once known (a customer's note or a
     * member's reply to an order message).
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => InboundEventType::class,
            'media' => 'array',
            'payload' => 'array',
            'channel_type' => ChannelType::class,
            'sender_role' => SenderRole::class,
            'routing_outcome' => RoutingOutcome::class,
            'processed_at' => 'datetime',
        ];
    }
}
