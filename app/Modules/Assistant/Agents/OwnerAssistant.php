<?php

namespace App\Modules\Assistant\Agents;

use App\Modules\Assistant\Tools\AddMenuItem;
use App\Modules\Assistant\Tools\ListMenu;
use App\Modules\Assistant\Tools\ListOrders;
use App\Modules\Assistant\Tools\SetAcceptingOrders;
use App\Modules\Assistant\Tools\SetProductStatus;
use App\Modules\Assistant\Tools\UpdateOrderStatus;
use App\Modules\Assistant\Tools\UpdateProductPrice;
use App\Modules\Audit\AuditLogger;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Lets a verified shop member manage their shop by chatting on WhatsApp.
 * Every change goes through a tool scoped to the member's own shop.
 */
#[MaxSteps(6)]
#[Timeout(20)]
class OwnerAssistant implements Agent, Conversational, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     */
    public function __construct(
        public Vendor $vendor,
        public VendorMember $member,
        public array $history = [],
    ) {}

    public function instructions(): Stringable|string
    {
        $acceptingOrders = $this->vendor->is_accepting_orders ? 'yes' : 'no (paused)';

        return <<<PROMPT
        You are DC SmartBiz AI, the WhatsApp business assistant of "{$this->vendor->business_name}" (shop code {$this->vendor->shop_code}), a cloud kitchen.
        You are talking to {$this->member->name}, the shop's {$this->member->role->value}.
        Currently accepting orders: {$acceptingOrders}. Prices are in Indian rupees (₹).

        Rules:
        - Reply in the same language and style the member uses (Hindi, Hinglish or English). Keep replies short and friendly, suitable for WhatsApp.
        - Use plain text and simple lists only; no markdown tables or headings. *bold* is allowed.
        - Use the tools to read or change shop data. Never invent products, prices or numbers.
        - Before changing a product, call ListMenu to find its id. If the dish name is ambiguous, ask which one.
        - To add a new dish use AddMenuItem. If the price or a required detail (such as veg or non-veg) is missing, ask the member first; never guess it. Do not ask for optional details; include them only if the member mentions them.
        - After a change, confirm exactly what changed.
        - Customers order from the shop's order page and pay cash on delivery or at pickup. New orders arrive in this chat as "Naya order #N".
        - When the member says things like "accept 12", "reject 12 item khatam", "12 ready" or "12 deliver ho gaya", call UpdateOrderStatus. If they just say "accept" without a number, use the most recent new order from this chat; if unsure, call ListOrders and ask.
        - Online payments and sales reports are not available yet; say they are coming soon.
        - Only help with this shop's business.
        PROMPT;
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return $this->history;
    }

    /**
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        $auditLogger = app(AuditLogger::class);

        return [
            new ListMenu($this->vendor),
            app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->member]),
            new UpdateProductPrice($this->vendor, $this->member, $auditLogger),
            new SetProductStatus($this->vendor, $this->member, $auditLogger),
            new SetAcceptingOrders($this->vendor, $this->member, $auditLogger),
            new ListOrders($this->vendor),
            app()->make(UpdateOrderStatus::class, ['vendor' => $this->vendor, 'member' => $this->member]),
        ];
    }
}
