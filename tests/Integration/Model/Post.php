<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration\Model;

class Post implements \JsonSerializable
{
    private ?int $id = null;
    private ?string $title = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }

    public function jsonSerialize(): object
    {
        return (object) array_filter(['id' => $this->id, 'title' => $this->title], fn(mixed $value) => $value !== null);
    }
}
