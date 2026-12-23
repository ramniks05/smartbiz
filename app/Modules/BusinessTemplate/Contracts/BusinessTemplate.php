<?php

namespace App\Modules\BusinessTemplate\Contracts;

use App\Modules\BusinessTemplate\Data\TemplateField;

/**
 * Describes one business category on top of the shared core platform.
 *
 * Bump version() whenever fields or workflows change so that vendors stay
 * pinned to the template version they were onboarded with.
 */
interface BusinessTemplate
{
    public function code(): string;

    public function name(): string;

    public function version(): int;

    /**
     * Words the category uses in messages and screens, e.g. "Menu" instead of "Catalogue".
     *
     * @return array<string, string>
     */
    public function terminology(): array;

    /**
     * @return list<TemplateField>
     */
    public function productFields(): array;

    /**
     * @return list<TemplateField>
     */
    public function vendorSettingFields(): array;

    /**
     * Names of the AI tools this category may expose to sellers and customers.
     *
     * @return list<string>
     */
    public function aiTools(): array;
}
