<?php

namespace App\Modules\WhatsApp\Services;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\InboundVendorResolver;
use App\Modules\Vendor\Services\VendorMemberDirectory;
use App\Modules\WhatsApp\Data\InboundRoute;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides which shop an inbound message belongs to and whether the sender
 * is one of its verified members or a customer. Identity comes only from
 * the receiving number, a shop code in the text and verified member phones.
 */
class InboundMessageRouter
{
    public function __construct(
        private InboundVendorResolver $vendorResolver,
        private VendorMemberDirectory $memberDirectory,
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

        if ($resolution->vendor !== null) {
            $isMember = $memberships->contains(fn (VendorMember $member): bool => $member->vendor_id === $resolution->vendor->id);

            return new InboundRoute(
                RoutingOutcome::Routed,
                $resolution->channel,
                $isMember ? SenderRole::Member : SenderRole::Customer,
                $resolution->vendor,
            );
        }

        if ($memberships->count() === 1) {
            return new InboundRoute(RoutingOutcome::Routed, ChannelType::Central, SenderRole::Member, $memberships->first()->vendor);
        }

        return new InboundRoute(
            RoutingOutcome::NeedsShopSelection,
            ChannelType::Central,
            $memberships->isEmpty() ? SenderRole::Customer : SenderRole::Member,
        );
    }
}
