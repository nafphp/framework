<?php

namespace Tests\Unit;

use Naf\Support\Plugin;
use Tests\NafTestCase;

class PluginTest extends NafTestCase
{
    public function testPluginStoresPathsCorrectly()
    {
        $plugin = new Plugin('test/package');

        $this->assertSame('test/package', $plugin->getName());

        $plugin->addConfigPath('/path/to/config.php');
        $plugin->addViewPath('/path/to/views');
        $plugin->addRouteFile('/path/to/routes.php');
        $plugin->addFunctionFile('/path/to/functions.php');
        $plugin->addViewHelperFile('/path/to/view_helpers.php');

        $this->assertSame(['/path/to/config.php'], $plugin->getConfigPaths());
        $this->assertSame(['/path/to/views'], $plugin->getViewPaths());
        $this->assertSame(['/path/to/routes.php'], $plugin->getRouteFiles());
        $this->assertSame(['/path/to/functions.php'], $plugin->getFunctionsFiles());
        $this->assertSame(['/path/to/view_helpers.php'], $plugin->getViewHelpersFiles());
    }

    public function testExplicitEqualityAndExclusionConstraints(): void
    {
        $plugin = new Plugin('test/package');
        $plugin->setVersion('1.2.3');

        self::assertTrue($plugin->satisfiesVersionConstraint('== 1.2.3'));
        self::assertFalse($plugin->satisfiesVersionConstraint('==1.2.4'));
        self::assertTrue($plugin->satisfiesVersionConstraint('!=1.2.4'));
        self::assertFalse($plugin->satisfiesVersionConstraint('!= 1.2.3'));
    }

    public function testPluginReportsWhetherItHasBooted()
    {
        $plugin = new Plugin('test/package');

        $this->assertFalse($plugin->isBooted());

        $plugin->boot();

        $this->assertTrue($plugin->isBooted());
    }

    public function testPluginBootsOnlyOnce()
    {
        $plugin = new Plugin('test/package');

        $tmpFile = tempnam(sys_get_temp_dir(), 'plugin_');
        file_put_contents($tmpFile, '<?php $GLOBALS["booted"] = ($GLOBALS["booted"] ?? 0) + 1;');

        try {
            $plugin->setBootstrapFile($tmpFile);
            $plugin->boot();
            $plugin->boot();
            $this->assertEquals(1, $GLOBALS['booted']);
        } finally {
            unlink($tmpFile);
        }
    }
}
