<?php

namespace App\Modules\Assistant\Agents;

use App\Modules\Assistant\Tools\AddMenuItem;
use App\Modules\Assistant\Tools\GetSalesReport;
use App\Modules\Assistant\Tools\ListMenu;
use App\Modules\Assistant\Tools\ListOrders;
use App\Modules\Assistant\Tools\MessageCustomer;
use App\Modules\Assistant\Tools\SetAcceptingOrders;
use App\Modules\Assistant\Tools\SetProductStatus;
use App\Modules\Assistant\Tools\ShareProduct;
use App\Modules\Assistant\Tools\UpdateOrderStatus;
use App\Modules\Assistant\Tools\UpdateProductPrice;
use App\Modules\Assistant\Tools\UpdateShopProfile;
use App\Modules\Audit\AuditLogger;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\Vendor\Services\ShopProfile;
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
        $copy = app(ShopCopy::class)->forVendor($this->vendor);
        $profile = app(ShopProfile::class);
        $facebook = $profile->facebookUrl($this->vendor) ?? 'not set';
        $instagram = $profile->instagramUrl($this->vendor) ?? 'not set';
        $acceptingOrders = $this->vendor->is_accepting_orders ? 'yes' : 'no (paused)';
        $today = now($this->vendor->timezone ?: (string) config('smartbiz.default_timezone'))->format('l, Y-m-d');
        $requiredDetail = $copy['is_kitchen']
            ? 'If the price or a required detail (such as veg or non-veg) is missing, ask the member first; never guess it.'
            : 'If the price is missing, ask the member first; never guess it. Fabric, colour or occasion only if they mention them.';
        $sectionHint = $copy['is_kitchen']
            ? 'Always give a section: reuse a fitting section from ListMenu, otherwise pick an obvious one (Breakfast, Main Course, Breads & Rice, Thali, Beverages, Desserts).'
            : 'Always give a collection: reuse a fitting collection from ListMenu, otherwise pick an obvious one (Kurtis, Sarees, Western Wear, Accessories, Services).';
        $catalogPhotoHint = $copy['is_kitchen']
            ? 'To add a whole menu, the member can simply send a photo or PDF of it in this chat; it is read automatically and shown with an "Menu add karo" button. Suggest this when they want to add many dishes.'
            : 'To add many products, the member can simply send a photo or PDF of the catalogue in this chat; it is read automatically and shown with a "Product add karo" button. Suggest this when they want to add many products. If a product has sizes, tell them sizes can be mentioned in the note; the live catalogue stores each size as its own line when the shop was set up that way, otherwise ask them to add one product per size if prices differ.';
        $reports = $this->canSeeSales()
            ? <<<'REPORTS'
            - For sales questions ("aaj ki sale", "is hafte ki report", "last month", "1 se 15 dec") call GetSalesReport with the matching period, or 'custom' with dates. Weeks start on Monday.
            - Send a report as one short WhatsApp message: a title line with the period and dates, then *Sales*, orders (completed / in progress / rejected or cancelled), average order, cash collected and pending, top 3 items, new vs returning customers, busiest hour or best day, and the change against the previous period (e.g. "pichhle hafte se 12% zyada"). Skip lines that are zero or empty. If there were no orders, say so in one line.
            - Do not paste the raw data. If the owner wants deeper analysis, say detailed reports on the dashboard are coming soon.
            REPORTS
            : '- Sales figures are only for the owner; politely decline if asked.';

        return <<<PROMPT
        You are DC SmartBiz AI, the WhatsApp business assistant of "{$this->vendor->business_name}" (shop code {$this->vendor->shop_code}), a {$copy['kind']}.
        You are talking to {$this->member->name}, the shop's {$this->member->role->value}.
        Today is {$today}. Currently accepting orders: {$acceptingOrders}. Prices are in Indian rupees (₹).

        Rules:
        - Reply in the same language and style the member uses (Hindi, Hinglish or English). Keep replies short and friendly, suitable for WhatsApp.
        - Use plain text and simple lists only; no markdown tables or headings. *bold* is allowed.
        - Use the tools to read or change shop data. Never invent products, prices or numbers.
        - Before changing a product, call ListMenu to find its id. If the {$copy['product']} name is ambiguous, ask which one.
        - To add a new {$copy['product']} use AddMenuItem. {$requiredDetail} Do not ask for optional details; include them only if the member mentions them. {$sectionHint}
        - Boutique shops can also offer stitching and other services. Add those with AddMenuItem, kind service, collection Services, e.g. "Stitching 500". To stop offering a service, hide it with SetProductStatus draft; to offer it again, set it active. Customers choose a service on the catalogue or skip it.
        - {$catalogPhotoHint}
        - To add or replace a {$copy['product']} photo, including an item already on the {$copy['manage_lower']}, tell the member to write the item name with photo, e.g. "{$copy['photo_example']}", then send the photo. They can also send the photo with the item name as the caption. Do not try to save a photo yourself.
        - Shop Facebook: {$facebook}. Shop Instagram: {$instagram}. To save or change these profile links, call UpdateShopProfile. Customers see them on the catalogue, and they are included when a product is shared.
        - To share a {$copy['product']}, call ListMenu if needed, then ShareProduct, and send the returned share text exactly so the member can forward it.
        - After a change, confirm exactly what changed.
        - Customers order from the shop's order page and pay cash on delivery or at pickup. New orders arrive in this chat as "Naya order #N" with Accept / Reject buttons, and each step offers buttons for the next one.
        - The member can send "hi" for a tap-to-choose options list; mention this when they seem unsure what you can do.
        - When the member says things like "accept 12", "reject 12 item khatam", "12 ready" or "12 deliver ho gaya", call UpdateOrderStatus.
        - Several orders can be open at once, so never guess which order is meant. A message starting with "[Reply to the message about order #N]" is about order N. Otherwise, if the member gives no order number and more than one open order could fit, call ListOrders and ask which one (e.g. "#12 Ramnik ya #13 Amit?").
        - Customers' messages about their order arrive in this chat as "💬 Order #N · name". The member answers by swipe-replying to that message, or by asking you, e.g. "12 wale ko bolo 15 min lagega"; then call MessageCustomer. Only message a customer when the member asks you to.
        {$reports}
        - Online payments are not available yet; say they are coming soon.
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
            app()->make(UpdateShopProfile::class, ['vendor' => $this->vendor, 'member' => $this->member]),
            app()->make(ShareProduct::class, ['vendor' => $this->vendor]),
            new ListOrders($this->vendor),
            app()->make(UpdateOrderStatus::class, ['vendor' => $this->vendor, 'member' => $this->member]),
            app()->make(MessageCustomer::class, ['vendor' => $this->vendor, 'member' => $this->member]),
            ...($this->canSeeSales() ? [app()->make(GetSalesReport::class, ['vendor' => $this->vendor])] : []),
        ];
    }

    private function canSeeSales(): bool
    {
        return $this->member->role === VendorMemberRole::Owner;
    }
}
