<?php

namespace Meklis\Network\Console\Tests;

use PHPUnit\Framework\TestCase;

abstract class SocketTestCase extends TestCase
{
    /** @var resource */
    protected $local;
    /** @var resource */
    protected $peer;

    protected function setUp(): void
    {
        [$this->local, $this->peer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    }

    protected function tearDown(): void
    {
        foreach ([$this->local, $this->peer] as $s) {
            if (is_resource($s)) {
                fclose($s);
            }
        }
    }

    protected function readPeer(): string
    {
        stream_set_blocking($this->peer, false);
        return (string)stream_get_contents($this->peer);
    }
}
