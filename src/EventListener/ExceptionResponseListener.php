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

use PSX\Http\Exception\StatusCodeException;
use PSX\Model\Error;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * ExceptionResponseListener
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
// runs after Symfony has logged the exception at priority 0, since setting a response stops the event
#[AsEventListener(event: KernelEvents::EXCEPTION, method: 'onKernelException', priority: -64)]
final class ExceptionResponseListener
{
    public function __construct(private bool $debug)
    {
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $headers = [];
        $exception = $event->getThrowable();
        if ($exception instanceof StatusCodeException) {
            $status = $exception->getStatusCode();
        } elseif ($exception instanceof HttpExceptionInterface) {
            // i.e. an unknown route or a not allowed method
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
        } elseif ($exception instanceof RequestExceptionInterface) {
            $status = 400;
        } else {
            $status = 500;
        }

        if ($this->debug) {
            $title = get_class($exception);
            $message = $exception->getMessage() . ' in ' . $exception->getFile() . ' on line ' . $exception->getLine();
        } else {
            // the message of a server error may contain internal details, so we only expose client error messages
            $title = Response::$statusTexts[$status] ?? 'Error';
            $message = $status < 500 ? $exception->getMessage() : $title;
        }

        $error = new Error();
        $error->setSuccess(false);
        $error->setTitle($title);
        $error->setMessage($message);
        if ($this->debug) {
            $error->setTrace($exception->getTraceAsString());
        }

        $event->setResponse(new JsonResponse($error, $status, $headers));
    }
}
