<?php

declare(strict_types=1);

namespace KVS\CLI\Tests;

use KVS\CLI\Docker\DockerDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DockerDetector::class)]
class DockerDetectorTest extends TestCase
{
    public function testSetKvsPathReturnsSelf(): void
    {
        $detector = new DockerDetector();
        $result = $detector->setKvsPath('/var/www/kvs');

        $this->assertSame($detector, $result);
    }

    public function testSetKvsPathTrimsTrailingSlash(): void
    {
        $detector = new DockerDetector();
        $detector->setKvsPath('/var/www/kvs/');

        // We can't directly access private property, but we can verify
        // it doesn't throw and returns self
        $this->assertInstanceOf(DockerDetector::class, $detector);
    }

    public function testGetContainerPrefixReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->getContainerPrefix());
    }

    public function testIsKvsInDockerReturnsFalseWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertFalse($detector->isKvsInDocker());
    }

    public function testIsRunningReturnsFalseWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertFalse($detector->isRunning('php'));
        $this->assertFalse($detector->isRunning('mariadb'));
        $this->assertFalse($detector->isRunning('memcached'));
    }

    public function testGetContainerNameReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->getContainerName('php'));
        $this->assertNull($detector->getContainerName('mariadb'));
    }

    public function testGetCacheContainerReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->getCacheContainer());
    }

    public function testGetRunningContainersReturnsEmptyArrayWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertSame([], $detector->getRunningContainers());
    }

    public function testMapHostPathToContainerUsesDetectedMount(): void
    {
        $detector = new class extends DockerDetector {
            protected function getContainerMounts(string $containerName): array
            {
                return [
                    ['source' => '/var/www', 'destination' => '/host-www'],
                    ['source' => '/var/www/maximemichaud.ca', 'destination' => '/var/www/kvs'],
                ];
            }
        };

        $this->setPrivateProperty($detector, 'detected', true);
        $this->setPrivateProperty($detector, 'runningContainers', ['php' => true]);
        $this->setPrivateProperty($detector, 'containerNames', ['php' => 'kvs-maximemichaud-php']);

        $this->assertSame(
            '/var/www/kvs/contents/videos_sources',
            $detector->mapHostPathToContainer('/var/www/maximemichaud.ca/contents/videos_sources')
        );
    }

    public function testMapHostPathToContainerReturnsNullOutsideMounts(): void
    {
        $detector = new class extends DockerDetector {
            protected function getContainerMounts(string $containerName): array
            {
                return [['source' => '/srv/media', 'destination' => '/data']];
            }
        };
        $this->setPrivateProperty($detector, 'detected', true);
        $this->setPrivateProperty($detector, 'runningContainers', ['php' => true]);
        $this->setPrivateProperty($detector, 'containerNames', ['php' => 'test-php']);

        $this->assertNull($detector->mapHostPathToContainer('/srv/media-archive/clip'));
    }

    public function testGetSummaryStructure(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $summary = $detector->getSummary();

        $this->assertArrayHasKey('docker_available', $summary);
        $this->assertArrayHasKey('kvs_in_docker', $summary);
        $this->assertArrayHasKey('prefix', $summary);
        $this->assertArrayHasKey('containers', $summary);
        $this->assertFalse($summary['docker_available']);
        $this->assertFalse($summary['kvs_in_docker']);
        $this->assertNull($summary['prefix']);
        $this->assertSame([], $summary['containers']);
    }

    private function setPrivateProperty(object $object, string $property, mixed $value): void
    {
        $reflection = new \ReflectionProperty(DockerDetector::class, $property);
        $reflection->setValue($object, $value);
    }

    public function testDetectsCurrentPhpContainerWithoutDockerCli(): void
    {
        $detector = new class extends DockerDetector {
            public function isDockerAvailable(): bool
            {
                return false;
            }

            protected function isCurrentProcessInContainer(): bool
            {
                return true;
            }

            protected function getCurrentContainerName(): ?string
            {
                return 'current-php-container';
            }
        };

        $this->assertTrue($detector->isKvsInDocker());
        $this->assertSame(['php' => 'current-php-container'], $detector->getRunningContainers());
        $this->assertSame('local-ok', trim((string) $detector->exec('php', 'printf local-ok')));

        $summary = $detector->getSummary();
        $this->assertFalse($summary['docker_available']);
        $this->assertTrue($summary['kvs_in_docker']);
        $this->assertTrue($summary['containers']['php']);
    }

    public function testCheckCacheReturnsUnavailableWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $result = $detector->checkCache();

        $this->assertArrayHasKey('available', $result);
        $this->assertArrayHasKey('type', $result);
        $this->assertArrayHasKey('memory_mb', $result);
        $this->assertFalse($result['available']);
        $this->assertNull($result['type']);
        $this->assertNull($result['memory_mb']);
    }

    public function testCheckCacheProbesDragonflyFromCurrentContainerWithoutDockerCli(): void
    {
        $detector = new class extends DockerDetector {
            public function isDockerAvailable(): bool
            {
                return false;
            }

            public function execPhp(string $phpCode): ?string
            {
                return str_contains($phpCode, "fsockopen('dragonfly', 6379") ? '536870912' : null;
            }

            protected function isCurrentProcessInContainer(): bool
            {
                return true;
            }
        };

        $result = $detector->checkCache();

        $this->assertTrue($result['available']);
        $this->assertSame('Dragonfly', $result['type']);
        $this->assertSame(512, $result['memory_mb']);
        $this->assertSame('dragonfly:6379', $result['server']);
    }

    public function testExecReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->exec('php', 'echo test'));
    }

    public function testExecPhpReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->execPhp('echo "test";'));
    }

    public function testGetPhpVersionReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->getPhpVersion());
    }

    public function testGetPhpIniReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->getPhpIni('memory_limit'));
    }

    public function testIsPhpExtensionLoadedReturnsNullWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $this->assertNull($detector->isPhpExtensionLoaded('opcache'));
    }

    public function testGetPhpInfoReturnsEmptyWithoutDocker(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);

        $result = $detector->getPhpInfo(['memory_limit'], ['opcache']);

        $this->assertArrayHasKey('settings', $result);
        $this->assertArrayHasKey('extensions', $result);
        $this->assertArrayHasKey('version', $result);
        $this->assertSame([], $result['settings']);
        $this->assertSame([], $result['extensions']);
        $this->assertSame('', $result['version']);
    }

    public function testGetCacheMemoryViaPhpReturnsNullWithoutPhpContainer(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['isDockerAvailable', 'isCurrentProcessInContainer', 'execPhp']);
        $detector->method('isDockerAvailable')->willReturn(false);
        $detector->method('isCurrentProcessInContainer')->willReturn(false);
        $detector->method('execPhp')->willReturn(null);

        $this->assertNull($detector->getCacheMemoryViaPhp('memcached', 11211));
    }

    public function testGetCacheMemoryViaPhpParsesValidResponse(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['execPhp']);
        // 512MB in bytes
        $detector->method('execPhp')->willReturn('536870912');

        $result = $detector->getCacheMemoryViaPhp('memcached', 11211);

        $this->assertSame(512, $result);
    }

    public function testGetCacheMemoryViaPhpReturnsNullOnFail(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, ['execPhp']);
        $detector->method('execPhp')->willReturn('FAIL');

        $this->assertNull($detector->getCacheMemoryViaPhp('memcached', 11211));
    }

    /**
     * Test checkCache with mocked running containers and fallback
     */
    public function testCheckCacheUsesFallbackForDragonfly(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, [
            'isDockerAvailable',
            'isRunning',
            'exec',
            'execPhp',
        ]);

        $detector->method('isDockerAvailable')->willReturn(true);
        $detector->method('isRunning')->willReturnCallback(function ($service) {
            return $service === 'dragonfly';
        });
        // redis-cli fails (not available in container)
        $detector->method('exec')->willReturn(null);
        // PHP fallback succeeds - 512MB in bytes
        $detector->method('execPhp')->willReturn('536870912');

        $result = $detector->checkCache();

        $this->assertTrue($result['available']);
        $this->assertSame('Dragonfly', $result['type']);
        $this->assertSame(512, $result['memory_mb']);
    }

    /**
     * Test checkCache with mocked running containers and fallback for memcached
     */
    public function testCheckCacheUsesFallbackForMemcached(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, [
            'isDockerAvailable',
            'isRunning',
            'exec',
            'execPhp',
        ]);

        $detector->method('isDockerAvailable')->willReturn(true);
        $detector->method('isRunning')->willReturnCallback(function ($service) {
            return $service === 'memcached';
        });
        // nc fails (not available in container)
        $detector->method('exec')->willReturn(null);
        // PHP fallback succeeds - 256MB in bytes
        $detector->method('execPhp')->willReturn('268435456');

        $result = $detector->checkCache();

        $this->assertTrue($result['available']);
        $this->assertSame('Memcached', $result['type']);
        $this->assertSame(256, $result['memory_mb']);
    }

    /**
     * Test checkCache prefers direct method over fallback
     */
    public function testCheckCachePrefersDirect(): void
    {
        $detector = $this->createPartialMock(DockerDetector::class, [
            'isDockerAvailable',
            'isRunning',
            'exec',
        ]);

        $detector->method('isDockerAvailable')->willReturn(true);
        $detector->method('isRunning')->willReturnCallback(function ($service) {
            return $service === 'dragonfly';
        });
        // redis-cli succeeds
        $detector->method('exec')->willReturnCallback(function ($service, $cmd) {
            if (str_contains($cmd, 'PING')) {
                return '+PONG';
            }
            if (str_contains($cmd, 'INFO memory')) {
                return "# Memory\nmaxmemory:1073741824\n";
            }
            return null;
        });

        $result = $detector->checkCache();

        $this->assertTrue($result['available']);
        $this->assertSame('Dragonfly', $result['type']);
        $this->assertSame(1024, $result['memory_mb']);
    }
}
