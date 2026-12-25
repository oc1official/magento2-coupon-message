<?php
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit;

require_once dirname(__DIR__) . '/bootstrap-local.php';

use PHPUnit\Framework\TestCase;

class ModuleNameTest extends TestCase
{
    public function testModuleXmlDeclaresTheModule(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/etc/module.xml');

        self::assertSame('Furman_CouponMessage', (string) $xml->module['name']);
    }
}
