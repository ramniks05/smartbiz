<?php

namespace Tests\Unit\Modules\BusinessTemplate\Templates\Boutique;

use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use PHPUnit\Framework\TestCase;

class BoutiqueTemplateTest extends TestCase
{
    public function test_uses_catalogue_words_and_clothing_fields(): void
    {
        $template = new BoutiqueTemplate;

        $this->assertSame('boutique', $template->code());
        $this->assertSame('Catalogue', $template->terminology()['catalog']);
        $this->assertContains('kind', array_map(fn ($field) => $field->key, $template->productFields()));
        $this->assertContains('fabric', array_map(fn ($field) => $field->key, $template->productFields()));
        $this->assertNotContains('food_preference', array_map(fn ($field) => $field->key, $template->productFields()));
        $this->assertTrue($template->vendorSettingFields()[4]->default);
    }
}
