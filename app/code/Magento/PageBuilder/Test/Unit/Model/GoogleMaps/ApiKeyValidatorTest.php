<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilder\Test\Unit\Model\GoogleMaps;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\HTTP\Adapter\Curl;
use Magento\Framework\HTTP\Adapter\CurlFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\PageBuilder\Model\GoogleMaps\ApiKeyValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class ApiKeyValidatorTest extends TestCase
{
    /**
     * @var resource[]
     */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            // phpcs:ignore Magento2.Security.InsecureFunction
            proc_terminate($server);
            // phpcs:ignore Magento2.Security.InsecureFunction
            proc_close($server);
        }
        $this->servers = [];
    }

    #[DataProvider('responseDataProvider')]
    public function testValidateResponse(int $status, string $apiKey, string $encodedKey, array $expected): void
    {
        $curl = $this->createCurlMock('https://www.google.com/maps/embed/v1/place?key=' . $encodedKey . '&q=Austin+TX');
        $curl->expects($this->once())->method('read')->willReturn('Response body');
        $curl->expects($this->once())->method('getErrno')->willReturn(0);
        $curl->expects($this->never())->method('getError');
        $curl->expects($this->once())->method('getInfo')->with(CURLINFO_HTTP_CODE)->willReturn($status);
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($curl);

        $validator = new ApiKeyValidator($factory);

        $this->assertSame($expected, $validator->validate($apiKey));
    }

    public static function responseDataProvider(): array
    {
        return [
            'success' => [200, 'test-key_123', 'test-key_123', ['responseMessage' => '', 'success' => true]],
            'forbidden' => [
                403,
                'test-key_123',
                'test-key_123',
                ['responseMessage' => 'Response body', 'success' => false]
            ],
            'redirect' => [
                302,
                'test-key_123',
                'test-key_123',
                ['responseMessage' => 'Response body', 'success' => false]
            ],
            'encoded key' => [200, 'key&+# =', 'key%26%2B%23+%3D', ['responseMessage' => '', 'success' => true]]
        ];
    }

    public function testValidateTransportError(): void
    {
        $curl = $this->createCurlMock('https://www.google.com/maps/embed/v1/place?key=test-key&q=Austin+TX');
        $curl->expects($this->once())->method('read')->willReturn('');
        $curl->expects($this->once())->method('getErrno')->willReturn(CURLE_OPERATION_TIMEDOUT);
        $curl->expects($this->once())->method('getError')->willReturn('Connection timed out');
        $curl->expects($this->never())->method('getInfo');
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($curl);

        $validator = new ApiKeyValidator($factory);

        $this->assertSame(
            ['responseMessage' => 'Connection timed out', 'success' => false],
            $validator->validate('test-key')
        );
    }

    #[DataProvider('rawResponseDataProvider')]
    public function testValidateUsesFinalStatusOfRealResponse(string $rawResponse, array $expected): void
    {
        $serverUrl = $this->startServer($rawResponse);
        $curl = new class ($serverUrl) extends Curl {
            /**
             * @var string|null
             */
            public ?string $requestedUrl = null;

            public function __construct(private readonly string $serverUrl)
            {
            }

            public function write($method, $url, $http_ver = '1.1', $headers = [], $body = '')
            {
                $this->requestedUrl = $url;

                return parent::write($method, $this->serverUrl, $http_ver, $headers, $body);
            }
        };
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($curl);

        $validator = new ApiKeyValidator($factory);

        $this->assertSame($expected, $validator->validate('test-key'));
        $this->assertSame('https://www.google.com/maps/embed/v1/place?key=test-key&q=Austin+TX', $curl->requestedUrl);
    }

    public static function rawResponseDataProvider(): array
    {
        $earlyHints = "HTTP/1.1 103 Early Hints\r\nLink: </style.css>; rel=preload; as=style\r\n\r\n";

        return [
            'early hints then success' => [
                $earlyHints . "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok",
                ['responseMessage' => '', 'success' => true]
            ],
            'early hints then forbidden' => [
                $earlyHints . "HTTP/1.1 403 Forbidden\r\nContent-Length: 9\r\nConnection: close\r\n\r\nForbidden",
                ['responseMessage' => 'Forbidden', 'success' => false]
            ],
            'forbidden' => [
                "HTTP/1.1 403 Forbidden\r\nContent-Length: 9\r\nConnection: close\r\n\r\nForbidden",
                ['responseMessage' => 'Forbidden', 'success' => false]
            ],
        ];
    }

    public function testValidateCreatesFreshAdapterForEachCall(): void
    {
        $url = 'https://www.google.com/maps/embed/v1/place?key=test-key&q=Austin+TX';
        $firstCurl = $this->createSuccessfulCurlMock($url);
        $secondCurl = $this->createSuccessfulCurlMock($url);
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->exactly(2))->method('create')->willReturn($firstCurl, $secondCurl);

        $validator = new ApiKeyValidator($factory);

        $this->assertSame(['responseMessage' => '', 'success' => true], $validator->validate('test-key'));
        $this->assertSame(['responseMessage' => '', 'success' => true], $validator->validate('test-key'));
    }

    public function testInjectedFactoryDoesNotUseObjectManager(): void
    {
        $instanceProperty = new ReflectionProperty(ObjectManager::class, '_instance');
        $originalInstance = $instanceProperty->getValue();
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->once())->method('create')->willReturn(
            $this->createSuccessfulCurlMock('https://www.google.com/maps/embed/v1/place?key=test-key&q=Austin+TX')
        );

        try {
            ObjectManager::setInstance($objectManager);
            $validator = new ApiKeyValidator($factory);

            $this->assertSame(['responseMessage' => '', 'success' => true], $validator->validate('test-key'));
        } finally {
            $instanceProperty->setValue(null, $originalInstance);
        }
    }

    public function testSubclassWithoutParentConstructorResolvesFactoryOnce(): void
    {
        $instanceProperty = new ReflectionProperty(ObjectManager::class, '_instance');
        $originalInstance = $instanceProperty->getValue();
        $url = 'https://www.google.com/maps/embed/v1/place?key=test-key&q=Austin+TX';
        $factory = $this->createMock(CurlFactory::class);
        $factory->expects($this->exactly(2))->method('create')->willReturn(
            $this->createSuccessfulCurlMock($url),
            $this->createSuccessfulCurlMock($url)
        );
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())->method('get')->with(CurlFactory::class)->willReturn($factory);

        try {
            ObjectManager::setInstance($objectManager);
            $validator = new class extends ApiKeyValidator {
                public function __construct()
                {
                }
            };

            $this->assertSame(['responseMessage' => '', 'success' => true], $validator->validate('test-key'));
            $this->assertSame(['responseMessage' => '', 'success' => true], $validator->validate('test-key'));
        } finally {
            $instanceProperty->setValue(null, $originalInstance);
        }
    }

    private function createCurlMock(string $expectedUrl): Curl&MockObject
    {
        $curl = $this->createMock(Curl::class);
        $curl->expects($this->once())->method('setOptions')->with(['timeout' => 10, 'header' => false]);
        $curl->expects($this->once())->method('write')->with('GET', $expectedUrl);

        return $curl;
    }

    private function createSuccessfulCurlMock(string $expectedUrl): Curl&MockObject
    {
        $curl = $this->createCurlMock($expectedUrl);
        $curl->expects($this->once())->method('read')->willReturn('ok');
        $curl->expects($this->once())->method('getErrno')->willReturn(0);
        $curl->expects($this->once())->method('getInfo')->with(CURLINFO_HTTP_CODE)->willReturn(200);

        return $curl;
    }

    /**
     * Start a one-shot HTTP server that answers the first request with the given raw bytes.
     *
     * The built-in PHP server cannot emit an informational response before the final one, so a raw socket
     * server runs in a child process while libcurl in this process parses the response.
     */
    private function startServer(string $rawResponse): string
    {
        $script = <<<'PHP'
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
fwrite(STDOUT, parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT) . "\n");
$connection = stream_socket_accept($server, 10);
$request = '';
while (!str_contains($request, "\r\n\r\n") && !feof($connection)) {
    $request .= fread($connection, 8192);
}
fwrite($connection, stream_get_contents(STDIN));
fclose($connection);
PHP;
        $pipes = [];
        // phpcs:ignore Magento2.Security.InsecureFunction
        $process = proc_open([PHP_BINARY, '-r', $script], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $this->servers[] = $process;
        fwrite($pipes[0], $rawResponse);
        fclose($pipes[0]);
        $port = (int)fgets($pipes[1]);
        if ($port === 0) {
            $this->fail('Test server did not start: ' . stream_get_contents($pipes[2]));
        }

        return 'http://127.0.0.1:' . $port . '/maps/embed/v1/place';
    }
}
