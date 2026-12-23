<?php

namespace App\Modules\WhatsApp\Data;

use App\Modules\WhatsApp\Enums\MediaType;
use InvalidArgumentException;

/**
 * A pre-approved WhatsApp template. Body and button values are positional,
 * matching {{1}}, {{2}}... in the approved template. The portal replaces
 * placeholders such as {first_name} with the recipient contact's details.
 */
final readonly class TemplateMessage
{
    /**
     * @param  list<string>  $bodyFields
     * @param  list<string>  $buttonValues
     * @param  array{latitude: string, longitude: string, name: string, address: string}|null  $location
     */
    public function __construct(
        public string $name,
        public string $language = 'en',
        public array $bodyFields = [],
        public ?string $headerField = null,
        public ?MediaType $headerMediaType = null,
        public ?string $headerMediaUrl = null,
        public ?string $headerDocumentName = null,
        public array $buttonValues = [],
        public ?string $copyCode = null,
        public ?array $location = null,
    ) {
        if ($headerMediaType === MediaType::Audio) {
            throw new InvalidArgumentException('Template headers support image, video or document media only.');
        }

        if (($headerMediaType === null) !== ($headerMediaUrl === null)) {
            throw new InvalidArgumentException('A template header media type and URL must be given together.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function toPayload(): array
    {
        $payload = [
            'template_name' => $this->name,
            'template_language' => $this->language,
        ];

        foreach ($this->bodyFields as $index => $value) {
            $payload['field_'.($index + 1)] = $value;
        }

        foreach ($this->buttonValues as $index => $value) {
            $payload['button_'.$index] = $value;
        }

        if ($this->headerField !== null) {
            $payload['header_field_1'] = $this->headerField;
        }

        if ($this->headerMediaType !== null) {
            $payload['header_'.$this->headerMediaType->value] = $this->headerMediaUrl;
        }

        if ($this->headerDocumentName !== null) {
            $payload['header_document_name'] = $this->headerDocumentName;
        }

        if ($this->copyCode !== null) {
            $payload['copy_code'] = $this->copyCode;
        }

        if ($this->location !== null) {
            $payload['location_latitude'] = $this->location['latitude'];
            $payload['location_longitude'] = $this->location['longitude'];
            $payload['location_name'] = $this->location['name'];
            $payload['location_address'] = $this->location['address'];
        }

        return $payload;
    }
}
