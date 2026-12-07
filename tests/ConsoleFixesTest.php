<?php

namespace Meklis\Network\Console\Tests;

require_once __DIR__ . '/Fakes.php';

use Meklis\Network\Console\Helpers\DefaultHelper;

class ConsoleFixesTest extends SocketTestCase
{
    public function testAsciiIsReturnedAsIs()
    {
        $this->assertSame("ab\x1b[0m\r\n#", (new FakeTelnet())->clean("ab\x1b[0m\r\n#"));
    }

    public function testCyrillicAndBoxDrawingAreKept()
    {
        $this->assertSame('Порт 1 — up ─│', (new FakeTelnet())->clean('Порт 1 — up ─│'));
    }

    public function testInvalidUtf8AndNonStandardSymbolsAreDropped()
    {
        $t = new FakeTelnet();
        $this->assertSame('ok!', $t->clean("ok\xff\xfe!"));
        $this->assertSame('ривет', $t->clean(substr('Привет', 1)));
        $this->assertSame('abcd', $t->clean("a\u{0085}b\u{200B}c\u{E000}d"));
        $this->assertSame(63, mb_substitute_character());
    }

    public function testFractionalStreamTimeoutIsHonored()
    {
        $t = new FakeTelnet();
        $this->assertSame($t, $t->setStreamTimeout(0.25));
        $this->assertSame(0.25, $t->streamTimeout());

        $t->applyTimeout($this->local, 0.25);
        $start = microtime(true);
        fgetc($this->local);
        $elapsed = microtime(true) - $start;
        $this->assertTrue(stream_get_meta_data($this->local)['timed_out']);
        $this->assertGreaterThanOrEqual(0.2, $elapsed);
        $this->assertLessThan(0.5, $elapsed);
    }

    public function testSetEol()
    {
        $h = new DefaultHelper();
        $this->assertSame($h, $h->setEol("\r"));
        $this->assertSame("\r", $h->getEol());
    }

    public function testTelnetNawsSendsBinarySizeWithEscapedIac()
    {
        $IAC = chr(255);
        fwrite($this->peer, $IAC . chr(253) . chr(31));
        (new FakeTelnet())->attach($this->local)->setWindowSize(512, 255);
        $this->assertSame(
            bin2hex($IAC . chr(251) . chr(31) . $IAC . chr(250) . chr(31) . "\x02\x00\x00\xff\xff" . $IAC . chr(240)),
            bin2hex($this->readPeer())
        );
    }

    public function testSshWindowSizeIsStoredBeforeLogin()
    {
        $s = new FakeSSH();
        restore_error_handler();
        $s->setWindowSize(512, 100);
        $this->assertSame([512, 100], $s->windowSize());
    }

    public function testSshWindowSizeAfterLoginThrows()
    {
        $s = (new FakeSSH())->attach($this->local);
        restore_error_handler();
        $this->expectExceptionMessage('Window size must be set before login()');
        $s->setWindowSize(512, 100);
    }

    public function testTelnetWriteFailureThrows()
    {
        $t = (new FakeTelnet())->attach(fopen('php://memory', 'r'));
        $this->expectExceptionMessage('Error writing to socket');
        @$t->write('show ver');
    }

    public function testSshRejectedPassword()
    {
        $s = new FakeSSH();
        restore_error_handler();
        $s->authResult = false;
        $this->expectExceptionMessage('Login or password is incorrect');
        $s->login('admin', 'bad');
    }

    public function testSshAuthenticationFailedWarning()
    {
        $s = new FakeSSH();
        restore_error_handler();
        $s->authResult = new \ErrorException('ssh2_auth_password(): Authentication failed for admin using password');
        $this->expectExceptionMessage('Login or password is incorrect');
        $s->login('admin', 'bad');
    }

    public function testSshOtherAuthErrorIsRethrown()
    {
        $s = new FakeSSH();
        restore_error_handler();
        $s->authResult = new \ErrorException('ssh2_auth_password(): Connection closed');
        $this->expectExceptionMessage('Connection closed');
        $s->login('admin', 'bad');
    }
}
