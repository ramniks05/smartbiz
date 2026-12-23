<?php

namespace App\Modules\BusinessTemplate;

use App\Modules\BusinessTemplate\Contracts\BusinessTemplate;
use App\Modules\Vendor\Models\Vendor;

final class BusinessTemplateRegistry
{
    /**
     * @var array<string, BusinessTemplate>
     */
    private array $templates = [];

    /**
     * @param  iterable<BusinessTemplate>  $templates
     */
    public function __construct(iterable $templates = [])
    {
        foreach ($templates as $template) {
            $this->register($template);
        }
    }

    public function register(BusinessTemplate $template): void
    {
        $this->templates[$template->code()] = $template;
    }

    public function has(string $code): bool
    {
        return isset($this->templates[$code]);
    }

    public function get(string $code): BusinessTemplate
    {
        return $this->templates[$code] ?? throw UnknownBusinessTemplateException::forCode($code);
    }

    public function forVendor(Vendor $vendor): BusinessTemplate
    {
        return $this->get($vendor->businessType->code);
    }

    /**
     * @return array<string, BusinessTemplate>
     */
    public function all(): array
    {
        return $this->templates;
    }
}
