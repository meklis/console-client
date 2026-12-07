<?php

namespace Meklis\Network\Console\Tests;

require_once __DIR__ . '/Fakes.php';

use Meklis\Network\Console\Helpers\DefaultHelper;

class PromptSilenceTest extends SocketTestCase
{
    const BANNER = "##########\n    REGION 142\n   Kravcova  19\n##########\n10_120_123_16>";

    protected function tearDown(): void
    {
        restore_error_handler();
        parent::tearDown();
    }

    private function telnet(DefaultHelper $helper = null)
    {
        $t = new FakeTelnet(5, 1);
        $t->setDeviceHelper($helper ?: new DefaultHelper());
        return $t->attach($this->local);
    }

    private function ssh(DefaultHelper $helper = null)
    {
        $s = new FakeSSH(5, 1);
        $s->setDeviceHelper($helper ?: new DefaultHelper());
        return $s->attach($this->local);
    }

    public function testDefaultSilenceIs50ms()
    {
        $this->assertSame(0.05, (new DefaultHelper())->getPromptSilenceTimeout());
    }

    public function testTelnetSkipsPromptLikeBanner()
    {
        fwrite($this->peer, self::BANNER);
        $buffer = $this->telnet()->waitPrompt('[>#]');
        $this->assertStringEndsWith('10_120_123_16>', $buffer);
        $this->assertStringContainsString('REGION 142', $buffer);
    }

    public function testTelnetWithoutSilenceStopsOnBanner()
    {
        fwrite($this->peer, self::BANNER);
        $buffer = $this->telnet((new DefaultHelper())->setPromptSilenceTimeout(0))->waitPrompt('[>#]');
        $this->assertSame('#', $buffer);
    }

    public function testTelnetExecReturnsOutputAndWaitsOnlyOnce()
    {
        fwrite($this->peer, "show ver\nVersion 1.2\nSW#");
        $start = microtime(true);
        $out = $this->telnet()->exec('show ver');
        $elapsed = microtime(true) - $start;
        $this->assertSame('Version 1.2', $out);
        $this->assertSame("show ver\n", $this->readPeer());
        $this->assertGreaterThanOrEqual(0.045, $elapsed);
        $this->assertLessThan(0.3, $elapsed);
    }

    public function testSshSkipsPromptLikeBanner()
    {
        fwrite($this->peer, self::BANNER);
        $buffer = $this->ssh()->waitPrompt('[>#]');
        $this->assertStringEndsWith('10_120_123_16>', $buffer);
        $this->assertStringContainsString('Kravcova', $buffer);
    }

    public function testSshExecReturnsOutput()
    {
        fwrite($this->peer, "show ver\nVersion 1.2\nSW#");
        $this->assertSame('Version 1.2', $this->ssh()->exec('show ver'));
    }
}
