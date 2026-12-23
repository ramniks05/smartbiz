<?php

namespace App\Modules\WhatsApp\Data;

use App\Modules\WhatsApp\Enums\MediaType;
use InvalidArgumentException;

/**
 * A WhatsApp interactive message: reply buttons, a list menu or a link
 * button. Button and row IDs come back in the customer's reply, so they
 * should identify the chosen option (e.g. a product ID).
 */
final readonly class InteractiveMessage
{
    private const MAX_BUTTONS = 3;

    private const MAX_BUTTON_TITLE_LENGTH = 20;

    private const MAX_LIST_ROWS = 10;

    private const MAX_ROW_TITLE_LENGTH = 24;

    private const MAX_ROW_DESCRIPTION_LENGTH = 72;

    /**
     * @param  array<string, mixed>  $typePayload
     */
    private function __construct(
        public string $type,
        public string $body,
        public array $typePayload,
        public ?string $headerText = null,
        public ?MediaType $headerMediaType = null,
        public ?string $headerMediaUrl = null,
        public ?string $footer = null,
    ) {
        if ($headerMediaType === MediaType::Audio) {
            throw new InvalidArgumentException('Interactive headers support image, video or document media only.');
        }

        if (($headerMediaType === null) !== ($headerMediaUrl === null)) {
            throw new InvalidArgumentException('An interactive header media type and URL must be given together.');
        }
    }

    /**
     * @param  list<string>  $buttonTitles  Up to three reply buttons.
     */
    public static function buttons(string $body, array $buttonTitles, ?string $headerText = null, ?string $footer = null, ?MediaType $headerMediaType = null, ?string $headerMediaUrl = null): self
    {
        if ($buttonTitles === [] || count($buttonTitles) > self::MAX_BUTTONS) {
            throw new InvalidArgumentException('An interactive message needs one to three buttons.');
        }

        $buttons = [];

        foreach (array_values($buttonTitles) as $index => $title) {
            self::assertMaxLength($title, self::MAX_BUTTON_TITLE_LENGTH, 'Button title');
            $buttons[(string) ($index + 1)] = $title;
        }

        return new self('button', $body, ['buttons' => $buttons], $headerText, $headerMediaType, $headerMediaUrl, $footer);
    }

    /**
     * @param  array<string, list<array{id: string, title: string, description?: string}>>  $sections  Rows keyed by section title.
     */
    public static function list(string $body, string $buttonText, array $sections, ?string $headerText = null, ?string $footer = null): self
    {
        self::assertMaxLength($buttonText, self::MAX_BUTTON_TITLE_LENGTH, 'List button text');

        $rowCount = array_sum(array_map('count', $sections));

        if ($rowCount === 0 || $rowCount > self::MAX_LIST_ROWS) {
            throw new InvalidArgumentException('A list message needs one to ten rows in total.');
        }

        $payloadSections = [];
        $sectionNumber = 0;

        foreach ($sections as $sectionTitle => $rows) {
            $sectionKey = 'section_'.(++$sectionNumber);
            $payloadRows = [];

            foreach (array_values($rows) as $rowIndex => $row) {
                self::assertMaxLength($row['title'], self::MAX_ROW_TITLE_LENGTH, 'Row title');
                self::assertMaxLength($row['description'] ?? '', self::MAX_ROW_DESCRIPTION_LENGTH, 'Row description');

                $payloadRows['row_'.($rowIndex + 1)] = [
                    'id' => $row['id'],
                    'row_id' => $row['id'],
                    'title' => $row['title'],
                    'description' => $row['description'] ?? '',
                ];
            }

            $payloadSections[$sectionKey] = ['title' => (string) $sectionTitle, 'id' => $sectionKey, 'rows' => $payloadRows];
        }

        return new self('list', $body, ['list_data' => ['button_text' => $buttonText, 'sections' => $payloadSections]], $headerText, footer: $footer);
    }

    public static function link(string $body, string $displayText, string $url, ?string $headerText = null, ?string $footer = null): self
    {
        self::assertMaxLength($displayText, self::MAX_BUTTON_TITLE_LENGTH, 'Link button text');

        return new self('cta_url', $body, ['cta_url' => ['display_text' => $displayText, 'url' => $url]], $headerText, footer: $footer);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $payload = [
            'interactive_type' => $this->type,
            'body_text' => $this->body,
            ...$this->typePayload,
        ];

        if ($this->headerMediaType !== null) {
            $payload['header_type'] = $this->headerMediaType->value;
            $payload['media_link'] = $this->headerMediaUrl;
        } elseif ($this->headerText !== null) {
            $payload['header_type'] = 'text';
            $payload['header_text'] = $this->headerText;
        }

        if ($this->footer !== null) {
            $payload['footer_text'] = $this->footer;
        }

        return $payload;
    }

    private static function assertMaxLength(string $value, int $maxLength, string $label): void
    {
        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException("{$label} [{$value}] exceeds {$maxLength} characters.");
        }
    }
}
