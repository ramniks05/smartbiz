<?php

namespace App\Modules\BusinessTemplate\Actions;

use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Contracts\BusinessTemplate;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\BusinessTemplate\Models\BusinessType;
use Illuminate\Support\Facades\DB;

/**
 * Records every registered template (code-defined) in the database so that
 * vendors can reference a business type and a pinned template version.
 * Existing version snapshots are never overwritten.
 */
class SyncBusinessTemplates
{
    public function __construct(private BusinessTemplateRegistry $registry) {}

    /**
     * @return list<BusinessType>
     */
    public function handle(): array
    {
        return DB::transaction(fn (): array => array_values(array_map(
            fn (BusinessTemplate $template): BusinessType => $this->syncTemplate($template),
            $this->registry->all(),
        )));
    }

    private function syncTemplate(BusinessTemplate $template): BusinessType
    {
        $businessType = BusinessType::updateOrCreate(
            ['code' => $template->code()],
            ['name' => $template->name(), 'current_version' => $template->version()],
        );

        $businessType->templateVersions()->firstOrCreate(
            ['version' => $template->version()],
            ['configuration' => $this->snapshot($template)],
        );

        return $businessType;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(BusinessTemplate $template): array
    {
        return [
            'name' => $template->name(),
            'terminology' => $template->terminology(),
            'product_fields' => array_map(fn (TemplateField $field): array => $field->toArray(), $template->productFields()),
            'vendor_setting_fields' => array_map(fn (TemplateField $field): array => $field->toArray(), $template->vendorSettingFields()),
            'ai_tools' => $template->aiTools(),
        ];
    }
}
