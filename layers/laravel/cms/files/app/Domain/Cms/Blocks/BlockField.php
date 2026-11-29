<?php

declare(strict_types=1);

namespace App\Domain\Cms\Blocks;

/** One field of a block type: the admin form is built from it, the validator checks the stored data against it and the JSON schema of the tools describes it. */
final readonly class BlockField
{
    /** What an image field holds: a file directly in `images/` of the media disk, never a path that leaves it. */
    public const string IMAGE_PATH_PATTERN = '^images/[A-Za-z0-9][A-Za-z0-9._-]{0,200}$';

    /**
     * @param  array<array-key, string>  $options  `Choice` only: allowed stored value => label
     * @param  string|null  $default  value a new block starts with
     * @param  string|null  $hint  help text of the admin form
     */
    public function __construct(
        public string $name,
        public BlockFieldType $type,
        public bool $required = false,
        public ?int $maxLength = null,
        public array $options = [],
        public ?string $default = null,
        public ?string $hint = null,
    ) {}

    /** The problem with `$value` (the field is present in the data), or null when it is valid. */
    public function problem(mixed $value): ?string
    {
        if ($this->type === BlockFieldType::Choice) {
            return $this->choiceProblem($value);
        }

        if ($value === null) {
            return $this->required ? 'is required' : null;
        }

        if ( ! is_string($value)) {
            return 'must be a string';
        }

        if ($this->required && trim($value) === '') {
            return 'is required';
        }

        if ($this->maxLength !== null && mb_strlen($value) > $this->maxLength) {
            return "must be at most {$this->maxLength} characters";
        }

        if ($this->type === BlockFieldType::Image && $value !== '' && preg_match('#' . self::IMAGE_PATH_PATTERN . '#', $value) !== 1) {
            return 'must be the path of an uploaded image (images/<file name>)';
        }

        return null;
    }

    /**
     * The field as the tools describe it to an assistant: name, kind, required, maximum length, allowed values, default and hint.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return array_filter([
            'name' => $this->name,
            'type' => $this->type->value,
            'required' => $this->required,
            'maxLength' => $this->maxLength,
            'allowedValues' => $this->options === [] ? null : array_map(strval(...), array_keys($this->options)),
            'default' => $this->default,
            'hint' => $this->hint,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * JSON schema of the value, equivalent to {@see self::problem()}: an optional field may also be null.
     *
     * @return array<string, mixed>
     */
    public function jsonSchema(): array
    {
        $schema = match ($this->type) {
            BlockFieldType::Choice => ['type' => 'string', 'enum' => array_map(strval(...), array_keys($this->options))],
            BlockFieldType::Image => ['type' => 'string', 'pattern' => self::IMAGE_PATH_PATTERN],
            BlockFieldType::Text, BlockFieldType::Textarea => ['type' => 'string'],
        };

        if ($this->maxLength !== null) {
            $schema['maxLength'] = $this->maxLength;
        }

        if ($this->required && $this->type !== BlockFieldType::Choice) {
            $schema['minLength'] = 1;
        }

        if ($this->default !== null) {
            $schema['default'] = $this->default;
        }

        if ($this->hint !== null) {
            $schema['description'] = $this->hint;
        }

        if ( ! $this->required) {
            $schema = ['anyOf' => [$schema, ['type' => 'null']]] + ($this->hint === null ? [] : ['description' => $this->hint]);
        }

        return $schema;
    }

    private function choiceProblem(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return $this->required ? 'is required' : null;
        }

        if ( ! is_string($value) && ! is_int($value)) {
            return 'must be one of: ' . implode(', ', array_map(strval(...), array_keys($this->options)));
        }

        foreach (array_keys($this->options) as $option) {
            if ((string) $option === (string) $value) {
                return null;
            }
        }

        return 'must be one of: ' . implode(', ', array_map(strval(...), array_keys($this->options)));
    }
}
