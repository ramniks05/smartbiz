<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Audit\AuditLogger;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SetAcceptingOrders implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private AuditLogger $auditLogger,
    ) {}

    public function description(): Stringable|string
    {
        return 'Open the shop for new orders or pause new orders (e.g. kitchen closed or too busy).';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate(['accepting_orders' => ['required', 'boolean']]);

        $this->vendor->update(['is_accepting_orders' => (bool) $validated['accepting_orders']]);

        $this->auditLogger->record('vendor.accepting_orders_updated', $this->vendor, [
            'accepting_orders' => $this->vendor->is_accepting_orders,
            'via' => 'whatsapp_assistant',
        ], $this->member, $this->vendor->id);

        return $this->vendor->is_accepting_orders
            ? 'The shop is now accepting orders.'
            : 'New orders are now paused.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'accepting_orders' => $schema->boolean()->required(),
        ];
    }
}
