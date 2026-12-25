<?php
/**
 * Furman_CouponMessage
 *
 * Checks package metadata: license, version, author and README.
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit;

use PHPUnit\Framework\TestCase;

class PackageTest extends TestCase
{
    private const MODULE_ROOT = __DIR__ . '/../..';

    /**
     * LICENSE contains the author's name.
     */
    public function testLicenseContainsAuthorName(): void
    {
        $license = file_get_contents(self::MODULE_ROOT . '/LICENSE');

        $this->assertNotFalse($license);
        $this->assertStringContainsString('Copyright (c) 2026 Artur Furmańczyk', $license);
        $this->assertStringContainsString('MIT License', $license);
        $this->assertStringContainsString('Permission is hereby granted, free of charge', $license);
    }

    /**
     * composer.json has version 2.0.1, and the author has no email field.
     */
    public function testComposerVersionIs201AndAuthorHasNoEmail(): void
    {
        $composer = json_decode(
            (string) file_get_contents(self::MODULE_ROOT . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame('2.0.1', $composer['version']);
        $this->assertSame('MIT', $composer['license']);
        $this->assertSame([['name' => 'Artur Furmańczyk']], $composer['authors']);
        $this->assertArrayNotHasKey('email', $composer['authors'][0]);
        $this->assertArrayHasKey('magento/module-quote', $composer['require']);
    }

    /**
     * README.md contains no "redis-cli".
     */
    public function testReadmeHasNoRedisCli(): void
    {
        $readme = strtolower((string) file_get_contents(self::MODULE_ROOT . '/README.md'));

        $this->assertStringNotContainsString('redis-cli', $readme);
    }
}
