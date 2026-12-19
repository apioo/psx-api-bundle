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

namespace PSX\ApiBundle\Http;

use PSX\Data\Exception\ParseException;
use PSX\Data\Exception\ReaderNotFoundException;
use PSX\Data\Exception\ReadException;
use PSX\Data\Payload;
use PSX\Data\Processor;
use PSX\Data\Reader\Json;
use PSX\Http\Exception\BadRequestException;
use PSX\Http\Exception\UnsupportedMediaTypeException;
use PSX\Schema\Attribute\Key;
use PSX\Schema\SchemaSource;
use PSX\Schema\Validation\ValidatorInterface;
use PSX\Schema\Visitor\TypeVisitor;
use Symfony\Component\HttpFoundation\Request;

/**
 * RequestReader
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
class RequestReader
{
    private Processor $processor;

    public function __construct(Processor $processor)
    {
        $this->processor = $processor;
    }

    /**
     * Returns the result of the reader for the request
     */
    public function getBody(Request $request, ?string $readerType = null): mixed
    {
        $data = (string) $request->getContent();

        $payload = Payload::create($data, $request->headers->get('Content-Type'));
        if ($readerType !== null) {
            $payload->setRwType($readerType);
        }

        try {
            return $this->processor->parse($payload);
        } catch (ParseException|ReadException $e) {
            throw new BadRequestException($e->getMessage(), previous: $e);
        } catch (ReaderNotFoundException $e) {
            throw new UnsupportedMediaTypeException($e->getMessage(), previous: $e);
        }
    }

    /**
     * Returns the query parameters as object of the provided class, every value is converted according to the type of the
     * property
     *
     * @param class-string $class
     */
    public function getQueryAs(Request $request, string $class): mixed
    {
        $query = $request->query->all();
        $data = new \stdClass();
        foreach ((new \ReflectionClass($class))->getProperties() as $property) {
            $attribute = $property->getAttributes(Key::class)[0] ?? null;
            $name = $attribute !== null ? $attribute->newInstance()->key : $property->getName();
            $type = $property->getType();
            if (!array_key_exists($name, $query) || !$type instanceof \ReflectionNamedType) {
                continue;
            }

            $value = $query[$name];
            // a value which does not match is kept as it is, so that the schema validation reports the error
            $data->{$name} = match ($type->getName()) {
                'int' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? $value,
                'float' => filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE) ?? $value,
                'bool' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $value,
                'array' => (array) $value,
                default => $value,
            };
        }

        $payload = Payload::create((string) json_encode($data), 'application/json');
        $payload->setRwType(Json::class);

        try {
            return $this->processor->read(SchemaSource::fromClass($class), $payload, new TypeVisitor());
        } catch (ReadException $e) {
            throw new BadRequestException($e->getMessage(), previous: $e);
        }
    }

    public function getBodyAs(Request $request, mixed $schema, ?ValidatorInterface $validator = null, ?string $readerType = null): mixed
    {
        $data = (string) $request->getContent();

        $payload = Payload::create($data, $request->headers->get('Content-Type'));
        if ($readerType !== null) {
            $payload->setRwType($readerType);
        }

        try {
            return $this->processor->read($schema, $payload, new TypeVisitor($validator));
        } catch (ReadException $e) {
            throw new BadRequestException($e->getMessage(), previous: $e);
        } catch (ReaderNotFoundException $e) {
            throw new UnsupportedMediaTypeException($e->getMessage(), previous: $e);
        }
    }
}
