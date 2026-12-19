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

namespace PSX\ApiBundle\ArgumentResolver;

use PSX\DateTime\OffsetDateTime;
use Psr\Http\Message\StreamInterface;
use PSX\Api\Attribute;
use PSX\ApiBundle\Http\RequestReader;
use PSX\Data\Body;
use PSX\Data\Reader;
use PSX\DateTime\LocalDate;
use PSX\DateTime\LocalDateTime;
use PSX\DateTime\LocalTime;
use PSX\Http\Exception\BadRequestException;
use PSX\Http\Stream\Stream;
use PSX\Record\Record;
use PSX\Record\RecordInterface;
use PSX\Schema\SchemaSource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

readonly class ValueResolver implements ValueResolverInterface
{
    public function __construct(private RequestReader $requestReader)
    {
    }

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $param = $this->getFirstAttribute($argument, Attribute\Param::class);
        if ($param instanceof Attribute\Param) {
            $name = $param->name ?? $argument->getName();
            return [$this->parseParameter($request->attributes->get($name), $argument, $name, 'path')];
        }

        $query = $this->getFirstAttribute($argument, Attribute\Query::class);
        if ($query instanceof Attribute\Query) {
            $type = $argument->getType();
            if ($type !== null && $this->isQueryObject($type)) {
                // the properties of the object are provided as separate query parameters
                return [$this->requestReader->getQueryAs($request, $type)];
            }

            $name = $query->name ?? $argument->getName();
            return [$this->parseParameter($request->query->get($name), $argument, $name, 'query')];
        }

        $header = $this->getFirstAttribute($argument, Attribute\Header::class);
        if ($header instanceof Attribute\Header) {
            $name = $header->name ?? $argument->getName();
            return [$this->parseParameter($request->headers->get($name), $argument, $name, 'header')];
        }

        $body = $this->getFirstAttribute($argument, Attribute\Body::class);
        if ($body instanceof Attribute\Body) {
            $result = $this->parseBody($argument, $request);
            if ($result === null && !$argument->isNullable() && $argument->getType() !== null) {
                throw new BadRequestException('Missing or invalid request body');
            }

            return [$result];
        }

        return [];
    }

    private function parseParameter(mixed $value, ArgumentMetadata $argument, string $name, string $location): mixed
    {
        if (!$argument->isNullable() && $value === null) {
            throw new BadRequestException('Missing ' . $location . ' parameter "' . $name . '"');
        }

        $type = $argument->getType();
        if ($type === null || $value === null) {
            return null;
        }

        return match ($type) {
            LocalDate::class, LocalDateTime::class, OffsetDateTime::class, LocalTime::class => $this->parseDateTime($type, (string) $value, $name, $location),
            'string' => (string) $value,
            'int' => $this->parseInteger($value, $name, $location),
            'float' => $this->parseFloat($value, $name, $location),
            'bool' => $this->parseBoolean($value, $name, $location),
            default => $value,
        };
    }

    private function isQueryObject(string $type): bool
    {
        return class_exists($type) && !in_array($type, [LocalDate::class, LocalDateTime::class, OffsetDateTime::class, LocalTime::class], true);
    }

    /**
     * @param class-string<LocalDate|LocalDateTime|OffsetDateTime|LocalTime> $type
     */
    private function parseDateTime(string $type, string $value, string $name, string $location): LocalDate|LocalDateTime|OffsetDateTime|LocalTime
    {
        try {
            return $type::parse($value);
        } catch (\Exception $e) {
            throw new BadRequestException('Invalid date or time value for ' . $location . ' parameter "' . $name . '"', previous: $e);
        }
    }

    private function parseInteger(mixed $value, string $name, string $location): int
    {
        // a plain cast would treat any text as zero
        if (preg_match('/^[+-]?\d+$/', (string) $value) !== 1) {
            throw new BadRequestException('Invalid integer value for ' . $location . ' parameter "' . $name . '"');
        }

        return (int) $value;
    }

    private function parseFloat(mixed $value, string $name, string $location): float
    {
        if (!is_numeric($value)) {
            throw new BadRequestException('Invalid number value for ' . $location . ' parameter "' . $name . '"');
        }

        return (float) $value;
    }

    private function parseBoolean(mixed $value, string $name, string $location): bool
    {
        // a plain cast would treat the string "false" as true
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            ?? throw new BadRequestException('Invalid boolean value for ' . $location . ' parameter "' . $name . '"');
    }

    private function parseBody(ArgumentMetadata $argument, Request $request): mixed
    {
        $type = $argument->getType();
        if ($type === null) {
            return null;
        }

        return match ($type) {
            StreamInterface::class => new Stream($request->getContent(true)),
            Body\Json::class => Body\Json::from($this->requestReader->getBody($request, Reader\Json::class)),
            Body\Form::class => Body\Form::from($this->requestReader->getBody($request, Reader\Form::class)),
            Body\Multipart::class => $this->requestReader->getBody($request, Reader\Multipart::class),
            'string' => (string) $request->getContent(),
            'array' => $this->parseList($request),
            Record::class, RecordInterface::class => $this->parseMap($request),
            default => trim((string) $request->getContent()) !== '' && class_exists($type) ? $this->requestReader->getBodyAs($request, SchemaSource::fromClass($type)) : null,
        };
    }

    /**
     * @return array<mixed>|null
     */
    private function parseList(Request $request): ?array
    {
        $data = $this->requestReader->getBody($request, Reader\Json::class);
        if ($data !== null && !is_array($data)) {
            throw new BadRequestException('The request body must be a JSON array');
        }

        return $data;
    }

    /**
     * @return Record<mixed>|null
     */
    private function parseMap(Request $request): ?Record
    {
        $data = $this->requestReader->getBody($request, Reader\Json::class);
        if ($data !== null && !$data instanceof \stdClass) {
            throw new BadRequestException('The request body must be a JSON object');
        }

        return $data !== null ? Record::from($data) : null;
    }

    /**
     * @param class-string $attributeClass
     */
    private function getFirstAttribute(ArgumentMetadata $argument, string $attributeClass): ?object
    {
        foreach ($argument->getAttributesOfType($attributeClass) as $attribute) {
            return $attribute;
        }

        return null;
    }
}
