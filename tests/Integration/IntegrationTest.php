<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PSX\Api\ScannerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends real requests through a Symfony kernel to verify that all attributes of the controller are handled, and that
 * the specification is generated from the same attributes
 */
class IntegrationTest extends TestCase
{
    private string $directory;
    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->bootKernel(true);
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();

        // the framework registers an exception handler on boot, PHPUnit expects that we remove it
        restore_exception_handler();

        (new Filesystem())->remove($this->directory);
    }

    public function testPathArguments(): void
    {
        $response = $this->send('GET', '/path/12/foo');

        $this->assertJsonResponse(200, ['id' => 12, 'name' => 'foo'], $response);
    }

    public function testDeclaredContentType(): void
    {
        $response = $this->send('GET', '/xml');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/xml', $response->headers->get('Content-Type'));
        $this->assertSame('<a/>', $response->getContent());
    }

    public function testInvalidPathArgument(): void
    {
        $this->assertSame(400, $this->send('GET', '/path/abc/foo')->getStatusCode());
    }

    public function testQueryArguments(): void
    {
        $response = $this->send('GET', '/query?text=foo&number=12&float=1.5&flag=false&date=2026-01-02&datetime=2026-01-02T10:11:12Z&time=10:11:12&start-index=8');

        $this->assertJsonResponse(200, [
            'text' => 'foo',
            'number' => 12,
            'float' => 1.5,
            'flag' => false,
            'date' => '2026-01-02',
            'datetime' => '2026-01-02T10:11:12Z',
            'time' => '10:11:12',
            'startIndex' => 8,
        ], $response);
    }

    public function testOptionalQueryArguments(): void
    {
        $response = $this->send('GET', '/query');

        $this->assertSame(200, $response->getStatusCode());
        $values = (array) json_decode((string) $response->getContent(), true);
        $this->assertSame([], array_filter($values, fn(mixed $value) => $value !== null));
    }

    public function testQueryObject(): void
    {
        $response = $this->send('GET', '/filter?id=7&title=123&unknown=1');

        $this->assertJsonResponse(200, ['id' => 7, 'title' => '123'], $response);
        $this->assertSame(400, $this->send('GET', '/filter?id=abc')->getStatusCode());
    }

    public function testListAndMapBody(): void
    {
        $this->assertJsonResponse(200, ['count' => 2], $this->send('POST', '/list', '[{}, {}]', 'application/json'));
        $this->assertJsonResponse(200, ['keys' => ['a']], $this->send('POST', '/map', '{"a": 1}', 'application/json'));
    }

    public function testInvalidInput(): void
    {
        foreach (['/query?number=abc', '/query?float=abc', '/query?date=nope', '/query?datetime=nope'] as $path) {
            $this->assertSame(400, $this->send('GET', $path)->getStatusCode(), $path);
        }

        foreach ([['/model', ''], ['/model', '{"id": "abc"}'], ['/model', '{'], ['/list', ''], ['/list', '{}'], ['/map', '[]'], ['/json', '{']] as [$path, $body]) {
            $this->assertSame(400, $this->send('POST', $path, $body, 'application/json')->getStatusCode(), $path . ' ' . $body);
        }
    }

    public function testMissingQueryArgument(): void
    {
        $this->assertSame(400, $this->send('GET', '/required')->getStatusCode());
    }

    public function testHeaderArgument(): void
    {
        $response = $this->send('GET', '/header', server: ['HTTP_X_API_KEY' => 'secret']);

        $this->assertJsonResponse(200, ['apiKey' => 'secret'], $response);
    }

    public function testModelBodyAndStatusCode(): void
    {
        $response = $this->send('POST', '/model', '{"id":1,"title":"foo"}', 'application/json');

        $this->assertJsonResponse(201, ['id' => 1, 'title' => 'foo'], $response);
    }

    public function testInvalidJsonBody(): void
    {
        $this->assertSame(400, $this->send('POST', '/model', '{"id":', 'application/json')->getStatusCode());
    }

    #[DataProvider('rawBodyProvider')]
    public function testRawBody(string $path, string $contentType, string $body): void
    {
        $response = $this->send('POST', $path, $body, $contentType);

        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();

        $this->assertSame(200, $response->getStatusCode(), $content);
        $this->assertStringStartsWith($contentType, (string) $response->headers->get('Content-Type'));
        if ($contentType === 'application/json') {
            $this->assertJsonStringEqualsJsonString($body, $content);
        } else {
            $this->assertSame($body, $content);
        }
    }

    public static function rawBodyProvider(): array
    {
        return [
            ['/json', 'application/json', '{"foo":["bar"]}'],
            ['/form', 'application/x-www-form-urlencoded', 'foo=bar&baz=1'],
            ['/text', 'text/plain', 'foo bar'],
            ['/binary', 'application/octet-stream', "\x00\x01\x02"],
        ];
    }

    public function testNoContent(): void
    {
        $response = $this->send('DELETE', '/delete/1');

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public function testOwnResponseKeepsStatusCode(): void
    {
        $this->assertJsonResponse(202, ['message' => 'accepted'], $this->send('GET', '/response'));
    }

    public function testException(): void
    {
        $response = $this->send('GET', '/error');
        $data = json_decode((string) $response->getContent());

        $this->assertSame(404, $response->getStatusCode());
        $this->assertFalse($data->success);
        $this->assertStringStartsWith('Post not found', $data->message);
    }

    public function testUnknownRoute(): void
    {
        $this->assertSame(404, $this->send('GET', '/unknown')->getStatusCode());
    }

    public function testMethodNotAllowed(): void
    {
        $response = $this->send('PUT', '/query');

        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame('GET', $response->headers->get('Allow'));
    }

    public function testExceptionDetailsInDebugMode(): void
    {
        $response = $this->send('GET', '/crash');
        $data = json_decode((string) $response->getContent());

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(\RuntimeException::class, $data->title);
        $this->assertStringStartsWith('Internal detail in ', $data->message);
        $this->assertNotEmpty($data->trace);
    }

    public function testExceptionIsLogged(): void
    {
        $this->send('GET', '/crash');

        $logger = $this->kernel->getContainer()->get('logger');
        $this->assertInstanceOf(MemoryLogger::class, $logger);
        $this->assertSame('Internal detail', ($logger->exceptions[0] ?? null)?->getMessage());
    }

    #[DataProvider('errorProvider')]
    public function testExceptionWithoutDebugMode(string $path, int $statusCode, string $title, string $message): void
    {
        $this->bootKernel(false);

        $response = $this->send('GET', $path);

        $this->assertJsonResponse($statusCode, ['success' => false, 'title' => $title, 'message' => $message], $response);
    }

    public static function errorProvider(): array
    {
        return [
            ['/crash', 500, 'Internal Server Error', 'Internal Server Error'],
            ['/error', 404, 'Not Found', 'Post not found'],
        ];
    }

    public function testSpecification(): void
    {
        $specification = $this->kernel->getContainer()->get(ScannerInterface::class)->generate();

        $operations = [];
        foreach ($specification->getOperations()->getAll() as $operation) {
            $operations[$operation->getMethod() . ' ' . $operation->getPath()] = [
                $operation->getReturn()->getCode(),
                array_keys($operation->getArguments()->getAll()),
            ];
        }

        // the response operation is not listed since a Symfony response does not describe a schema
        unset($operations['GET /response']);

        $this->assertEquals([
            'GET /path/:id/:name' => [200, ['id', 'name']],
            'GET /query' => [200, ['text', 'number', 'float', 'flag', 'date', 'datetime', 'time', 'start-index']],
            'GET /required' => [200, ['text']],
            'GET /header' => [200, ['X-Api-Key']],
            'POST /model' => [201, ['payload']],
            'POST /json' => [200, ['body']],
            'POST /form' => [200, ['body']],
            'POST /text' => [200, ['body']],
            'POST /binary' => [200, ['body']],
            'DELETE /delete/:id' => [204, ['id']],
            'GET /crash' => [200, []],
            'GET /error' => [200, []],
        ], $operations);
    }

    public function testGenerateCommand(): void
    {
        $tester = new CommandTester((new Application($this->kernel))->find('generate:sdk'));
        $tester->execute(['type' => 'spec-typeapi', '--output' => $this->directory . '/output']);

        $tester->assertCommandIsSuccessful();

        $data = json_decode((string) file_get_contents($this->directory . '/output/output-spec-typeapi.json'));
        $this->assertNotEmpty((array) $data->operations);
    }

    public function testPushCommandIsAvailable(): void
    {
        $command = (new Application($this->kernel))->find('api:push');

        $this->assertNotEmpty($command->getDefinition()->getArguments());
    }

    private function bootKernel(bool $debug): void
    {
        if (isset($this->kernel)) {
            $this->tearDown();
        }

        $this->directory = sys_get_temp_dir() . '/psx-api-bundle-' . bin2hex(random_bytes(8));
        mkdir($this->directory . '/output', recursive: true);

        $this->kernel = new TestKernel($this->directory, $debug);
        $this->kernel->boot();
    }

    private function send(string $method, string $uri, ?string $body = null, ?string $contentType = null, array $server = []): Response
    {
        if ($contentType !== null) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        return $this->kernel->handle(Request::create($uri, $method, server: $server, content: $body));
    }

    private function assertJsonResponse(int $statusCode, array $expect, Response $response): void
    {
        $this->assertSame($statusCode, $response->getStatusCode(), (string) $response->getContent());
        $this->assertEquals($expect, json_decode((string) $response->getContent(), true));
    }
}
