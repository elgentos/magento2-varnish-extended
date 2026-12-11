<?php

declare(strict_types=1);

namespace Elgentos\VarnishExtended\Test\Unit\Model;

use Elgentos\VarnishExtended\Model\Config;
use Elgentos\VarnishExtended\Model\PurgeCache;
use Laminas\Http\Client\Adapter\Socket;
use Laminas\Uri\Uri;
use Magento\CacheInvalidate\Model\SocketFactory;
use Magento\Framework\Cache\InvalidateLogger;
use Magento\PageCache\Model\Cache\Server;
use PHPUnit\Framework\TestCase;

class PurgeCacheTest extends TestCase
{
    public function testDefaultHeaderSizeBatchesTags(): void
    {
        $tags = ['((^|,)vendor_faq(,|$))', '((^|,)vendor_faq_2(,|$))'];

        $this->assertPurgeChunks($tags, [implode('|', $tags)]);
    }

    public function testCustomHeaderSizeIncludesDelimiterAndSplitsOnlyWhenExceeded(): void
    {
        $this->assertPurgeChunks(['aa', 'bb', 'cc'], ['aa|bb', 'cc'], 5);
    }

    private function assertPurgeChunks(array $tags, array $expectedChunks, ?int $maxHeaderSize = null): void
    {
        $server = $this->createMock(Uri::class);
        $server->method('getHost')->willReturn('varnish');
        $server->method('getPort')->willReturn(80);
        $cacheServer = $this->createMock(Server::class);
        $cacheServer->method('getUris')->willReturn([$server]);
        $chunks = [];
        $socket = $this->createMock(Socket::class);
        $socket->method('write')->willReturnCallback(
            function ($method, $uri, $version, $headers) use (&$chunks): void {
                $chunks[] = $headers[PurgeCache::HEADER_X_MAGENTO_TAGS_PATTERN];
            }
        );
        $socketFactory = $this->createMock(SocketFactory::class);
        $socketFactory->method('create')->willReturn($socket);
        $logger = $this->createMock(InvalidateLogger::class);
        $config = $this->createMock(Config::class);
        $config->method('getUseSoftPurging')->willReturn(false);

        if ($maxHeaderSize === null) {
            $purge = new PurgeCache($cacheServer, $socketFactory, $logger, $config);
        } else {
            $purge = new PurgeCache($cacheServer, $socketFactory, $logger, $config, $maxHeaderSize);
        }

        self::assertTrue($purge->sendPurgeRequest($tags));
        self::assertSame($expectedChunks, $chunks);
    }
}
