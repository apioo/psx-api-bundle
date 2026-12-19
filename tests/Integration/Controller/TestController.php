<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration\Controller;

use Psr\Http\Message\StreamInterface;
use PSX\Api\Attribute\Body;
use PSX\Api\Attribute\Header;
use PSX\Api\Attribute\Param;
use PSX\Api\Attribute\Query;
use PSX\Api\Attribute\StatusCode;
use PSX\ApiBundle\Tests\Integration\Model\Post;
use PSX\Data\Body\Form;
use PSX\Data\Body\Json;
use PSX\DateTime\LocalDate;
use PSX\DateTime\LocalDateTime;
use PSX\DateTime\LocalTime;
use PSX\Http\Exception\NotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class TestController extends AbstractController
{
    #[Route('/path/{id}/{name}', methods: ['GET'])]
    public function path(#[Param] int $id, #[Param('name')] string $userName): Json
    {
        return Json::from(['id' => $id, 'name' => $userName]);
    }

    #[Route('/query', methods: ['GET'])]
    public function query(
        #[Query] ?string $text,
        #[Query] ?int $number,
        #[Query] ?float $float,
        #[Query] ?bool $flag,
        #[Query] ?LocalDate $date,
        #[Query] ?LocalDateTime $datetime,
        #[Query] ?LocalTime $time,
        #[Query('start-index')] ?int $startIndex,
    ): Json {
        return Json::from([
            'text' => $text,
            'number' => $number,
            'float' => $float,
            'flag' => $flag,
            'date' => $date?->toString(),
            'datetime' => $datetime?->toString(),
            'time' => $time?->toString(),
            'startIndex' => $startIndex,
        ]);
    }

    #[Route('/required', methods: ['GET'])]
    public function required(#[Query] string $text): Json
    {
        return Json::from(['text' => $text]);
    }

    #[Route('/header', methods: ['GET'])]
    public function header(#[Header('X-Api-Key')] string $apiKey): Json
    {
        return Json::from(['apiKey' => $apiKey]);
    }

    #[Route('/model', methods: ['POST'])]
    #[StatusCode(201)]
    public function model(#[Body] Post $payload): Post
    {
        return $payload;
    }

    #[Route('/json', methods: ['POST'])]
    public function jsonBody(#[Body] Json $body): Json
    {
        return $body;
    }

    #[Route('/form', methods: ['POST'])]
    public function form(#[Body] Form $body): Form
    {
        return $body;
    }

    #[Route('/text', methods: ['POST'])]
    public function text(#[Body] string $body): string
    {
        return $body;
    }

    #[Route('/binary', methods: ['POST'])]
    public function binary(#[Body] StreamInterface $body): StreamInterface
    {
        return $body;
    }

    #[Route('/delete/{id}', methods: ['DELETE'])]
    #[StatusCode(204)]
    public function delete(#[Param] int $id): Post
    {
        return new Post();
    }

    #[Route('/response', methods: ['GET'])]
    #[StatusCode(200)]
    public function response(): JsonResponse
    {
        return new JsonResponse(['message' => 'accepted'], 202);
    }

    #[Route('/crash', methods: ['GET'])]
    public function crash(): Post
    {
        throw new \RuntimeException('Internal detail');
    }

    #[Route('/error', methods: ['GET'])]
    public function error(): Post
    {
        throw new NotFoundException('Post not found');
    }
}
