<?php

namespace IlmLV\ProxyScraper\Tests\Unit\Scrapers;

use IlmLV\ProxyScraper\Exceptions\ScraperException;
use IlmLV\ProxyScraper\Scrapers\JsonScraper;
use IlmLV\ProxyScraper\Tests\Support\MockClientFactory;
use IlmLV\ProxyScraper\Tests\Support\StubJsonScraper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

class JsonScraperTest extends TestCase
{
    public function testParsesSingleJsonObject(): void
    {
        $scraper = new StubJsonScraper(MockClientFactory::fromFixture('Sources/jsonobject.json'));

        $proxies = iterator_to_array($scraper->get(), false);

        $this->assertCount(1, $proxies);
        $this->assertSame('http://1.2.3.4:8080', (string) $proxies[0]);
    }

    public function testMissingPropertyThrowsScraperException(): void
    {
        $scraper = new StubJsonScraper(MockClientFactory::fromString('{"ip":"1.2.3.4"}'));

        $this->expectException(ScraperException::class);
        iterator_to_array($scraper->get());
    }

    public function testHttpFailureThrowsScraperException(): void
    {
        $scraper = new StubJsonScraper(MockClientFactory::fromString('', 500));

        $this->expectException(ScraperException::class);
        iterator_to_array($scraper->get());
    }

    public function testHttpStatusIsKeptAsExceptionCode(): void
    {
        // e.g. a provider's rate limit: callers can tell it apart via getCode().
        $scraper = new StubJsonScraper(MockClientFactory::fromString('', 429));

        try {
            iterator_to_array($scraper->get());
            $this->fail('Expected ScraperException');
        } catch (ScraperException $e) {
            $this->assertSame(429, $e->getCode());
        }
    }

    public function testErrorPropertyRejectsReportedError(): void
    {
        $client = MockClientFactory::fromString('{"error":"no more proxies left"}');
        $scraper = new class ($client) extends StubJsonScraper {
            protected ?string $errorProperty = 'error';
        };

        $this->expectException(ScraperException::class);
        $this->expectExceptionMessage('Source reported error: no more proxies left');
        iterator_to_array($scraper->get());
    }

    public function testErrorPropertyFollowsDotPathAndEncodesStructuredErrors(): void
    {
        $client = MockClientFactory::fromString('{"meta":{"error":{"code":7,"message":"bad key"}}}');
        $scraper = new class ($client) extends StubJsonScraper {
            protected ?string $errorProperty = 'meta.error';
        };

        $this->expectException(ScraperException::class);
        $this->expectExceptionMessage('Source reported error: {"code":7,"message":"bad key"}');
        iterator_to_array($scraper->get());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyErrorValues(): array
    {
        return [
            'null' => ['null'],
            'false' => ['false'],
            'empty string' => ['""'],
            'empty array' => ['[]'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyErrorValues')]
    public function testErrorPropertyIgnoresEmptyValues(string $errorJson): void
    {
        $client = MockClientFactory::fromString(
            '{"ip":"1.2.3.4","port":"8080","protocol":"http","error":' . $errorJson . '}'
        );
        $scraper = new class ($client) extends StubJsonScraper {
            protected ?string $errorProperty = 'error';
        };

        $proxies = iterator_to_array($scraper->get(), false);

        $this->assertSame('http://1.2.3.4:8080', (string) $proxies[0]);
    }

    public function testErrorFieldIsIgnoredWhenErrorPropertyUnset(): void
    {
        $scraper = new StubJsonScraper(MockClientFactory::fromString('{"error":"no more proxies left"}'));

        $this->expectException(ScraperException::class);
        $this->expectExceptionMessage('Failed to extract');
        iterator_to_array($scraper->get());
    }

    public function testProtocolsMapYieldsOneForcedProxyPerUrl(): void
    {
        // Single-object endpoint per protocol; the map key forces each proxy's
        // protocol (the object carries none). The same body is served for both URLs.
        $body = json_encode(['ip' => '1.2.3.4', 'port' => '8080']);
        $client = MockClientFactory::router(fn (): MockResponse => new MockResponse($body));

        $scraper = new class ($client) extends JsonScraper {
            protected array $protocols = [
                'http' => 'https://json.test/http',
                'socks5' => 'https://json.test/socks5',
            ];
        };

        $proxies = array_map('strval', iterator_to_array($scraper->get(), false));

        $this->assertSame(['http://1.2.3.4:8080', 'socks5://1.2.3.4:8080'], $proxies);
    }
}
