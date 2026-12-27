<?php

namespace App\Modules\WhatsApp\Services;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\InboundVendorResolver;
use App\Modules\Vendor\Services\VendorMemberDirectory;
use App\Modules\WhatsApp\Data\InboundRoute;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides which shop an inbound message belongs to and whether the sender
 * is one of its verified members or a customer. Identity comes only from
 * the receiving number, a shop code in the text and verified member phones.
 *
 * The central number is also the company's own business line, so there a
 * message reaches a shop only when it carries the shop code, follows one
 * within the open session, or replies to a message the shop sent. "Exit"
 * closes the session; anything else is left to the central account's own bots.
 */
class InboundMessageRouter
{
    public function __construct(
        private InboundVendorResolver $vendorResolver,
        private VendorMemberDirectory $memberDirectory,
        private CentralShopSession $shopSession,
    ) {}

    public function route(InboundEvent $event): InboundRoute
    {
        if ($event->event_type === InboundEventType::Status) {
            return new InboundRoute(RoutingOutcome::StatusUpdate);
        }

        $resolution = $event->receiving_phone_number_id === null
            ? null
            : $this->vendorResolver->resolve($event->receiving_phone_number_id, $event->body);

        if ($resolution === null) {
            return new InboundRoute(RoutingOutcome::UnknownReceivingNumber);
        }

        $memberships = $event->sender_phone_number === null
            ? new Collection
            : $this->memberDirectory->activeMembershipsForPhone($event->sender_phone_number);

        $isCentral = $resolution->channel === ChannelType::Central && $event->sender_phone_number !== null;
        $isExit = $isCentral && $resolution->vendor === null && $this->shopSession->isExit($event->body);

        if ($isCentral && $resolution->vendor !== null) {
            $this->shopSession->open($event->sender_phone_number, $resolution->vendor);
        }

        if ($isExit) {
            $this->shopSession->close($event->sender_phone_number);
        }

        $vendor = $resolution->vendor ?? ($event->sender_phone_number === null || $isExit
            ? null
            : $this->shopOfRepliedMessage($event) ?? $this->shopSession->shopFor($event->sender_phone_number));

        if ($vendor === null) {
            return new InboundRoute(
                RoutingOutcome::NeedsShopSelection,
                ChannelType::Central,
                $memberships->isEmpty() ? SenderRole::Customer : SenderRole::Member,
            );
        }

        $isMember = $memberships->contains(fn (VendorMember $member): bool => $member->vendor_id === $vendor->id);

        return new InboundRoute(
            RoutingOutcome::Routed,
            $resolution->channel,
            $isMember ? SenderRole::Member : SenderRole::Customer,
            $vendor,
        );
    }

    /**
     * The shop whose message the sender tapped a button on or swiped to reply to.
     */
    private function shopOfRepliedMessage(InboundEvent $event): ?Vendor
    {
        if ($event->replied_to_message_id === null) {
            return null;
        }

        return OutboundMessage::query()
            ->with('vendor')
            ->where('whatsapp_message_id', $event->replied_to_message_id)
            ->where('recipient_phone_number', $event->sender_phone_number)
            ->whereHas('vendor', fn (Builder $query) => $query->active())
            ->first()
            ?->vendor;
    }
}
