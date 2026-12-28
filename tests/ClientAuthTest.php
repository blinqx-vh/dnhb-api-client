<?php
declare(strict_types = 1);

namespace Dnhb\ApiClient\Tests;

use Dnhb\ApiClient\Auth\Auth;
use Dnhb\ApiClient\Client;
use Dnhb\ApiClient\Contract\AbstractGetApiRequest;
use Dnhb\ApiClient\Contract\AuthInterface;
use Dnhb\ApiClient\Exception\ApiClientConnectException;
use Dnhb\ApiClient\Exception\ApiClientInvalidArgumentException;
use Dnhb\ApiClient\Exception\ApiClientResponseException;
use Dnhb\ApiClient\Request\WithArrayResult;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;

final class ClientAuthTest extends TestCase
{
    private const AUTH_VALUE = 'fake-value';

    /** @var array */
    private $history = [];

    public function testApiKeyIsSentAsHeader(): void
    {
        $this->client(Auth::apiKey(self::AUTH_VALUE), new Response(200, [], '{"data":[]}'))->send($this->request());

        $request = $this->history[0]['request'];
        self::assertSame(self::AUTH_VALUE, $request->getHeaderLine('x-api-key'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('https://api.hypotheekbond.nl/v1/test?page=2', (string) $request->getUri());
    }

    public function testApiKeyIsKeptWhenTheRequestOptionsContainHeaders(): void
    {
        $this->client(Auth::apiKey(self::AUTH_VALUE), new Response(200, [], '{"data":[]}'))
            ->send($this->request(['headers' => ['X-Custom' => 'custom']]));

        $request = $this->history[0]['request'];
        self::assertSame(self::AUTH_VALUE, $request->getHeaderLine('x-api-key'));
        self::assertSame('custom', $request->getHeaderLine('X-Custom'));
    }

    public function testWhitespaceAroundTheApiKeyIsRemoved(): void
    {
        self::assertSame(self::AUTH_VALUE, Auth::apiKey(" " . self::AUTH_VALUE . "\n")->getValue());
    }

    public function testApiKeyWithAControlCharacterIsRejected(): void
    {
        $this->expectException(ApiClientInvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^The API key contains invalid characters$/');

        Auth::apiKey("fake\nvalue");
    }

    public function testTokenIsSentAsQueryParameter(): void
    {
        $this->client(Auth::token(self::AUTH_VALUE), new Response(200, [], '{"data":[]}'))->send($this->request());

        $request = $this->history[0]['request'];
        self::assertSame('page=2&token=' . self::AUTH_VALUE, $request->getUri()->getQuery());
        self::assertFalse($request->hasHeader('x-api-key'));
    }

    /**
     * @dataProvider failures
     *
     * @param Response|callable $failure
     */
    public function testFailedRequestThrowsTheExpectedException($failure, string $expectedException): void
    {
        try {
            $this->client(Auth::apiKey(self::AUTH_VALUE), $failure)->send($this->request());
        } catch (Throwable $e) {
            self::assertInstanceOf($expectedException, $e);
            for ($current = $e; $current !== null; $current = $current->getPrevious()) {
                self::assertStringContainsString('v1/test', $current->getMessage());
                self::assertStringNotContainsString(self::AUTH_VALUE, $current->getMessage());
            }

            return;
        }

        self::fail('No exception was thrown');
    }

    public static function failures(): array
    {
        $body = '{"error":{"code":0,"message":"v1/test failed"}}';

        return [
            '403'              => [new Response(403, [], $body), ApiClientResponseException::class],
            '500'              => [new Response(500, [], $body), ServerException::class],
            'connection error' => [
                // Same message format as Guzzle's CurlFactory.
                static function (RequestInterface $request) {
                    return Create::rejectionFor(
                        new ConnectException('cURL error 28: timed out for ' . $request->getUri(), $request)
                    );
                },
                ApiClientConnectException::class,
            ],
        ];
    }

    /**
     * @param Response|callable $result
     */
    private function client(AuthInterface $auth, $result): Client
    {
        $stack = HandlerStack::create(new MockHandler([$result]));
        $stack->push(Middleware::history($this->history));

        return new Client(new \GuzzleHttp\Client(['handler' => $stack]), $auth);
    }

    private function request(array $options = []): AbstractGetApiRequest
    {
        return new class($options) extends AbstractGetApiRequest {
            use WithArrayResult;

            protected $baseUrl = 'v1/test';

            public function __construct(array $options)
            {
                $this->options = $options;
            }

            public function getRequestParams(): array
            {
                return ['page' => 2];
            }
        };
    }
}
