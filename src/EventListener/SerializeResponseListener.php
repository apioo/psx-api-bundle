<?php
/*
 * PSX is an open source PHP framework to develop RESTful APIs.
 * For the current version and information visit <https://phpsx.org>
 *
 * Copyright (c) Christoph Kappestein <christoph.kappestein@gmail.com>
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

declare(strict_types=1);

namespace PSX\ApiBundle\EventListener;

use Closure;
use PSX\Api\Attribute\StatusCode;
use PSX\ApiBundle\Http\ResponseBuilder;
use PSX\Http\Environment\HttpResponseInterface;
use ReflectionFunction;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * SerializeResponseListener
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
#[AsEventListener(event: KernelEvents::VIEW, method: 'onKernelView')]
final readonly class SerializeResponseListener
{
    public function __construct(private ResponseBuilder $responseBuilder)
    {
    }

    public function onKernelView(ViewEvent $event): void
    {
        $result = $event->getControllerResult();
        $response = $this->responseBuilder->build($result, $event->getRequest());

        // a response which the controller has created already contains the fitting status code
        if (!$result instanceof Response && !$result instanceof HttpResponseInterface) {
            $statusCode = $this->getStatusCode($event);
            if ($statusCode !== null) {
                $response->setStatusCode($statusCode);
            }
        }

        $event->setResponse($response);
    }

    private function getStatusCode(ViewEvent $event): ?int
    {
        // Symfony 8.1 has deprecated the controller arguments event property
        $metadata = $event->controllerMetadata ?? $event->controllerArgumentsEvent;
        $controller = $metadata?->getController();
        if ($controller === null) {
            return null;
        }

        if (is_array($controller)) {
            $reflection = new ReflectionMethod($controller[0], $controller[1]);
        } elseif (is_object($controller) && !$controller instanceof Closure) {
            $reflection = new ReflectionMethod($controller, '__invoke');
        } else {
            $reflection = new ReflectionFunction(Closure::fromCallable($controller));
        }

        $attribute = $reflection->getAttributes(StatusCode::class)[0] ?? null;

        return $attribute?->newInstance()->code;
    }
}
