<?php

namespace Meklis\Network\Console\Tests;

require_once __DIR__ . '/Fakes.php';

use Meklis\Network\Console\Helpers\Bdcom;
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

    public function testDefaultSilenceIs10ms()
    {
        $this->assertSame(0.01, (new DefaultHelper())->getPromptSilenceTimeout());
    }

    public function testTelnetSkipsPromptLikeBanner()
    {
        fwrite($this->peer, self::BANNER);
        $buffer = $this->telnet()->waitPrompt('[>#]');
        $this->assertStringEndsWith('10_120_123_16>', $buffer);
        $this->assertStringContainsString('REGION 142', $buffer);
    }

    public function testTelnetAcceptsPromptFollowedByNegotiation()
    {
        // IAC WILL ECHO, IAC DO NAWS right after the prompt
        fwrite($this->peer, "Username:" . chr(255) . chr(251) . chr(1) . chr(255) . chr(253) . chr(31));
        $telnet = $this->telnet(new Bdcom());
        $buffer = $telnet->waitPrompt('ame:');
        $this->assertSame('Username:', $buffer);
        $this->assertSame(chr(255) . chr(254) . chr(1) . chr(255) . chr(252) . chr(31), $this->readPeer());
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
        $this->assertGreaterThanOrEqual(0.009, $elapsed);
        $this->assertLessThan(0.3, $elapsed);
    }

    public function testCdataPaginationIsContinued()
    {
        fwrite($this->peer, "show onu\nonu 1\n--More ( Press 'Q' to quit )--onu 2\nOLT(config)#");
        $out = $this->telnet(new \Meklis\Network\Console\Helpers\Cdata())->exec('show onu');
        $this->assertStringContainsString('onu 1', $out);
        $this->assertStringContainsString('onu 2', $out);
        $this->assertSame("show onu\n\n", $this->readPeer());
    }

    /**
     * @requires extension sockets
     */
    public function testFailedQuickAckFallsBackToPlainReads()
    {
        fwrite($this->peer, self::BANNER);
        $t = $this->telnet();
        $t->setTcpSocket(socket_import_stream($this->local));
        $this->assertStringEndsWith('10_120_123_16>', $t->waitPrompt('[>#] ?\z'));
        $this->assertNull($t->tcpSocket());
    }

    public function testSshSkipsPromptLikeBanner()
    {
        fwrite($this->peer, self::BANNER);
        $buffer = $this->ssh()->waitPrompt('[>#]');
        $this->assertStringEndsWith('10_120_123_16>', $buffer);
        $this->assertStringContainsString('Kravcova', $buffer);
    }

    public function testSshKeepsChunkReadWhileCheckingSilence()
    {
        $banner = str_repeat("#####\n", 200) . "SW>";
        fwrite($this->peer, $banner);
        $buffer = $this->ssh()->waitPrompt('[>#]');
        $this->assertSame($banner, $buffer);
    }

    public function testSshExecReturnsOutput()
    {
        fwrite($this->peer, "show ver\nVersion 1.2\nSW#");
        $this->assertSame('Version 1.2', $this->ssh()->exec('show ver'));
    }
}
