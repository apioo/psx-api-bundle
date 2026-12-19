<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PSX\Api\Attribute\Header;
use PSX\Api\Attribute\Query;
use PSX\ApiBundle\ArgumentResolver\ValueResolver;
use PSX\ApiBundle\Http\RequestReader;
use PSX\Http\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

class ValueResolverTest extends TestCase
{
    public function testCustomQueryName(): void
    {
        $argument = new ArgumentMetadata('startIndex', 'string', false, false, null, attributes: [new Query('start-index')]);
        $request = Request::create('/?start-index=foo');

        $this->assertSame(['foo'], $this->resolve($request, $argument));
    }

    public function testCustomHeaderName(): void
    {
        $argument = new ArgumentMetadata('apiKey', 'string', false, false, null, attributes: [new Header('X-Api-Key')]);
        $request = Request::create('/', server: ['HTTP_X_API_KEY' => 'foo']);

        $this->assertSame(['foo'], $this->resolve($request, $argument));
    }

    #[DataProvider('booleanProvider')]
    public function testBoolean(string $value, bool $expect): void
    {
        $argument = new ArgumentMetadata('flag', 'bool', false, false, null, attributes: [new Query()]);
        $request = Request::create('/?flag=' . $value);

        $this->assertSame([$expect], $this->resolve($request, $argument));
    }

    public static function booleanProvider(): array
    {
        return [
            ['true', true],
            ['1', true],
            ['false', false],
            ['0', false],
            ['', false],
        ];
    }

    public function testInvalidBoolean(): void
    {
        $this->expectException(BadRequestException::class);

        $argument = new ArgumentMetadata('flag', 'bool', false, false, null, attributes: [new Query()]);

        $this->resolve(Request::create('/?flag=foo'), $argument);
    }

    private function resolve(Request $request, ArgumentMetadata $argument): array
    {
        $resolver = new ValueResolver($this->createStub(RequestReader::class));

        return [...$resolver->resolve($request, $argument)];
    }
}
