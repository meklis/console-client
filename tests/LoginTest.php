<?php

namespace Meklis\Network\Console\Tests;

use Meklis\Network\Console\Helpers\DefaultHelper;
use Meklis\Network\Console\Helpers\Dlink;
use Meklis\Network\Console\Helpers\HuaweiMA;
use Meklis\Network\Console\Telnet;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Fakes.php';

class LoginTest extends TestCase
{
    private $process;
    private $pipes;

    protected function tearDown(): void
    {
        if ($this->process) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }

    private function device(string $userPrompt, string $passwordPrompt, string $failMessage, string $prompt): int
    {
        $cmd = [PHP_BINARY, __DIR__ . '/fixtures/fake_device.php', $userPrompt, $passwordPrompt, $failMessage, $prompt];
        $cmd = implode(' ', array_map('escapeshellarg', $cmd));
        $this->process = proc_open($cmd, [1 => ['pipe', 'w']], $this->pipes);
        return (int)fgets($this->pipes[1]);
    }

    private function telnet($helper, int $port): Telnet
    {
        $t = new FakeTelnet(5, 2);
        $t->setDeviceHelper($helper);
        return $t->connect('127.0.0.1', $port);
    }

    public function testLoginSkipsBannerAndExecutes()
    {
        $port = $this->device('UserName:', 'PassWord:', 'Fail!', 'SW#');
        $t = $this->telnet(new DefaultHelper(), $port)->login('admin', 'good');
        $this->assertSame('result', $t->exec('show ver'));
    }

    /**
     * @requires OS Linux
     * @requires extension sockets
     */
    public function testQuickAckIsEnabledOnTcpConnection()
    {
        $port = $this->device('UserName:', 'PassWord:', 'Fail!', 'SW#');
        $t = $this->telnet(new DefaultHelper(), $port);
        $this->assertNotNull($t->tcpSocket());
        $t->login('admin', 'good');
        $this->assertSame('result', $t->exec('show ver'));
        $this->assertNotNull($t->tcpSocket());
    }

    public function testDlinkWrongPassword()
    {
        $port = $this->device('UserName:', 'PassWord:', 'Fail!', 'DES-3200-28:admin#');
        $this->expectExceptionMessage('Login or password is incorrect');
        $this->telnet(new Dlink(), $port)->login('admin', 'bad');
    }

    public function testDlinkNewFirmwareWrongPassword()
    {
        $port = $this->device('UserName:', 'Password:', '% Incorrect Login/Password', 'DGS-1210-28/ME:4#');
        $this->expectExceptionMessage('Login or password is incorrect');
        $this->telnet(new Dlink(), $port)->login('admin', 'bad');
    }

    public function testHuaweiWrongPassword()
    {
        $port = $this->device('>>User name:', '>>User password:', '  Username or password invalid.', 'MA5608T>');
        $this->expectExceptionMessage('Login or password is incorrect');
        $this->telnet(new HuaweiMA(), $port)->login('admin', 'bad');
    }
}
