<?php

namespace Meklis\Network\Console\Tests;

use Meklis\Network\Console\Helpers\DefaultHelper;
use Meklis\Network\Console\Telnet;
use PHPUnit\Framework\TestCase;

class EnvConfigTest extends TestCase
{
    private const VARS = [
        'CONSOLE_CLIENT_TIMEOUT',
        'CONSOLE_CLIENT_STREAM_TIMEOUT',
        'CONSOLE_CLIENT_PROMPT_SILENCE',
        'CONSOLE_CLIENT_TCP_QUICKACK',
    ];

    protected function tearDown(): void
    {
        foreach (self::VARS as $name) {
            putenv($name);
        }
    }

    public function testDefaultsWithoutEnv()
    {
        $t = new FakeTelnet();
        $this->assertSame(1.0, $t->streamTimeout());
        $this->assertSame(10, $t->connectTimeout());
        $this->assertSame(0.01, (new DefaultHelper())->getPromptSilenceTimeout());
    }

    public function testEnvOverridesDefaults()
    {
        putenv('CONSOLE_CLIENT_TIMEOUT=3');
        putenv('CONSOLE_CLIENT_STREAM_TIMEOUT=0.5');
        putenv('CONSOLE_CLIENT_PROMPT_SILENCE=0.05');
        $t = new FakeTelnet();
        $this->assertSame(0.5, $t->streamTimeout());
        $this->assertSame(3.0, $t->connectTimeout());
        $this->assertSame(0.05, (new DefaultHelper())->getPromptSilenceTimeout());
    }

    public function testExplicitValuesWinOverEnv()
    {
        putenv('CONSOLE_CLIENT_TIMEOUT=3');
        putenv('CONSOLE_CLIENT_STREAM_TIMEOUT=0.5');
        putenv('CONSOLE_CLIENT_PROMPT_SILENCE=0.05');
        $t = new FakeTelnet(7, 2.5);
        $this->assertSame(2.5, $t->streamTimeout());
        $this->assertSame(7, $t->connectTimeout());
        $this->assertSame(0, (new DefaultHelper())->setPromptSilenceTimeout(0)->getPromptSilenceTimeout());
    }

    public function testInvalidNumberThrows()
    {
        putenv('CONSOLE_CLIENT_STREAM_TIMEOUT=fast');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CONSOLE_CLIENT_STREAM_TIMEOUT');
        new Telnet();
    }

    public function testNegativeNumberThrows()
    {
        putenv('CONSOLE_CLIENT_PROMPT_SILENCE=-1');
        $this->expectException(\InvalidArgumentException::class);
        (new DefaultHelper())->getPromptSilenceTimeout();
    }

    public function testInvalidBoolThrows()
    {
        putenv('CONSOLE_CLIENT_TCP_QUICKACK=maybe');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CONSOLE_CLIENT_TCP_QUICKACK');
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        (new Telnet())->connect('127.0.0.1', $port);
    }

    /**
     * @requires OS Linux
     * @requires extension sockets
     */
    public function testQuickAckCanBeDisabled()
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        $t = (new FakeTelnet())->connect('127.0.0.1', $port);
        $this->assertNotNull($t->tcpSocket());

        putenv('CONSOLE_CLIENT_TCP_QUICKACK=off');
        $t = (new FakeTelnet())->connect('127.0.0.1', $port);
        $this->assertNull($t->tcpSocket());
    }
}
