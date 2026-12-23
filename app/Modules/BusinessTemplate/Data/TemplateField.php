<?php

namespace App\Modules\BusinessTemplate\Data;

use App\Modules\BusinessTemplate\Enums\FieldType;
use Illuminate\Validation\Rule;

/**
 * A category-specific attribute declared by a business template, e.g. the
 * "food_preference" of a dish or the "eggless" flag of a cake.
 */
final readonly class TemplateField
{
    /**
     * @param  list<string>  $options  Allowed values for select fields.
     */
    public function __construct(
        public string $key,
        public string $label,
        public FieldType $type,
        public bool $required = false,
        public array $options = [],
        public mixed $default = null,
        public ?int $min = null,
        public ?int $max = null,
    ) {}

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        $rules = [$this->required ? 'required' : 'nullable'];

        $rules = [...$rules, ...match ($this->type) {
            FieldType::Text => ['string', 'max:'.($this->max ?? 255)],
            FieldType::Integer, FieldType::Money => array_values(array_filter([
                'integer',
                'min:'.($this->min ?? 0),
                $this->max === null ? null : 'max:'.$this->max,
            ])),
            FieldType::Boolean => ['boolean'],
            FieldType::Select => [Rule::in($this->options)],
            FieldType::Time => ['date_format:H:i'],
        }];

        return $rules;
    }

    /**
     * @return array{key: string, label: string, type: string, required: bool, options: list<string>, default: mixed, min: ?int, max: ?int}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'required' => $this->required,
            'options' => $this->options,
            'default' => $this->default,
            'min' => $this->min,
            'max' => $this->max,
        ];
    }
}
