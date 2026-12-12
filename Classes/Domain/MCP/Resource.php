<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\MCP;

use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
class Resource implements \JsonSerializable
{
    protected function __construct(
        public readonly string $uri,
        public readonly string $name,
        public readonly ?string $title = null,
        public readonly ?string $description = null,
        public readonly ?string $mimeType = null,
        public readonly ?int $size = null,
        public readonly ?string $text = null,
        public readonly ?string $blob = null,
    ) {
    }

    /**
     * Create a Resource DTO to use for `resources/list`
     * @return Resource
     */
    public static function createForListing(
        string $uri,
        string $name,
        ?string $title = null,
        ?string $description = null,
        ?string $mimeType = null,
        ?int $size = null
    ): self {
        return new self(
            uri: $uri,
            name: $name,
            title: $title,
            description: $description,
            mimeType: $mimeType,
            size: $size
        );
    }

    public static function createTextResource(
        string $uri,
        string $name,
        string $text,
        ?string $title = null,
        ?string $description = null,
        ?string $mimeType = null,
        ?int $size = null,
    ): self {
        return new Resource(
            uri: $uri,
            name: $name,
            title: $title,
            description: $description,
            mimeType: $mimeType,
            size: $size,
            text: $text
        );
    }

    public static function createBlobResource(
        string $uri,
        string $name,
        string $data,
        ?string $title = null,
        ?string $description = null,
        ?string $mimeType = null,
        ?int $size = null,
    ): self {
        $blob = base64_encode($data);
        return new self(
            uri: $uri,
            name: $name,
            title: $title,
            description: $description,
            mimeType: $mimeType,
            size: $size,
            blob: $blob,
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        $data = [
            'uri' => $this->uri,
            'name' => $this->name,
        ];

        if ($this->title) {
            $data['title'] = $this->title;
        }

        if ($this->description) {
            $data['description'] = $this->description;
        }

        if ($this->mimeType) {
            $data['mimeType'] = $this->mimeType;
        }

        if ($this->size !== null) {
            $data['size'] = $this->size;
        }

        if ($this->text !== null) {
            $data['text'] = $this->text;
        }

        if ($this->blob !== null) {
            $data['blob'] = $this->blob;
        }

        return $data;
    }
}
