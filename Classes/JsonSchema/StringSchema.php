<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\JsonSchema;

class StringSchema extends AbstractSchema
{
    protected string $type = 'string';

    /**
     * @param array<mixed> $enum
     */
    public function __construct(
        ?string $description = null,
        mixed $default = null,
        protected ?int $minLength = null,
        protected ?int $maxLength = null,
        protected ?string $pattern = null,
        protected ?string $format = null,
        protected ?array $enum = null
    ) {
        parent::__construct($description, $default);
    }

    /** @param list<string> $values */
    public function setEnum(array $values): void
    {
        $this->enum = \array_values(\array_unique($values));
        \sort($this->enum, SORT_STRING);
        if ($this->default !== null && !\in_array($this->default, $this->enum, true)) {
            $this->default = null;
        }
    }

    /** @return array<mixed>|null */
    public function getEnum(): ?array
    {
        return $this->enum;
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        $data = parent::jsonSerialize();
        if ($this->minLength !== null) {
            $data['minLength'] = $this->minLength;
        }
        if ($this->maxLength !== null) {
            $data['maxLength'] = $this->maxLength;
        }
        if ($this->pattern !== null) {
            $data['pattern'] = $this->pattern;
        }
        if ($this->format !== null) {
            $data['format'] = $this->format;
        }
        if ($this->enum !== null) {
            if ($this->enum === []) {
                // An empty enum is invalid in draft-07. This schema accepts no value.
                $data['not'] = new \stdClass();
            } else {
                $data['enum'] = $this->enum;
            }
        }
        return $data;
    }
}
