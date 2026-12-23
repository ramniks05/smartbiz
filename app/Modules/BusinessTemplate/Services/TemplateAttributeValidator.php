<?php

namespace App\Modules\BusinessTemplate\Services;

use App\Modules\BusinessTemplate\Contracts\BusinessTemplate;
use App\Modules\BusinessTemplate\Data\TemplateField;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates category-specific attributes against a business template and
 * strips any keys the template does not declare.
 */
class TemplateAttributeValidator
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateProductAttributes(BusinessTemplate $template, array $attributes): array
    {
        return $this->validate($template->productFields(), $attributes);
    }

    /**
     * Validates vendor settings, filling declared defaults for missing values.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateVendorSettings(BusinessTemplate $template, array $settings): array
    {
        $fields = $template->vendorSettingFields();

        foreach ($fields as $field) {
            if (! array_key_exists($field->key, $settings) && $field->default !== null) {
                $settings[$field->key] = $field->default;
            }
        }

        return $this->validate($fields, $settings);
    }

    /**
     * @param  list<TemplateField>  $fields
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $fields, array $input): array
    {
        $rules = [];
        $attributeNames = [];

        foreach ($fields as $field) {
            $rules[$field->key] = $field->rules();
            $attributeNames[$field->key] = $field->label;
        }

        return Validator::make($input, $rules, attributes: $attributeNames)->validate();
    }
}
