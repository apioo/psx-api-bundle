<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration\Controller;

use PSX\Api\Attribute\Body;
use PSX\Api\Attribute\Outgoing;
use PSX\Api\Attribute\Query;
use PSX\ApiBundle\Tests\Integration\Model\Post;
use PSX\Data\Body\Json;
use PSX\Record\Record;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Arguments which the specification parser can not describe, so they are not part of the specification tests
 */
class InputController extends AbstractController
{
    #[Route('/filter', methods: ['GET'])]
    public function filter(#[Query] ?Post $filter): Json
    {
        return Json::from(['id' => $filter?->getId(), 'title' => $filter?->getTitle()]);
    }

    #[Route('/list', methods: ['POST'])]
    public function listBody(#[Body] array $payload): Json
    {
        return Json::from(['count' => count($payload)]);
    }

    #[Route('/xml', methods: ['GET'])]
    #[Outgoing(200, 'application/xml')]
    public function xml(): string
    {
        return '<a/>';
    }

    #[Route('/map', methods: ['POST'])]
    public function mapBody(#[Body] Record $payload): Json
    {
        return Json::from(['keys' => array_keys($payload->getAll())]);
    }
}
