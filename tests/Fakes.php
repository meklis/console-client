<?php

namespace Meklis\Network\Console\Tests;

use Meklis\Network\Console\SSH;
use Meklis\Network\Console\Telnet;

class FakeTelnet extends Telnet
{
    public function attach($socket)
    {
        $this->socket = $socket;
        return $this;
    }

    public function setTcpSocket($s)
    {
        $this->tcpSocket = $s;
        return $this;
    }

    public function tcpSocket()
    {
        return $this->tcpSocket;
    }

    public function clean($s)
    {
        return $this->removeNotASCIISymbols($s);
    }

    public function streamTimeout()
    {
        return $this->stream_timeout_sec;
    }

    public function connectTimeout()
    {
        return $this->timeout;
    }

    public function applyTimeout($stream, $timeout)
    {
        $this->applyStreamTimeout($stream, $timeout);
    }
}

class FakeSSH extends SSH
{
    public function attach($session)
    {
        $this->session = $session;
        return $this;
    }

    public $authResult = true;

    protected function authPassword($username, $password)
    {
        if ($this->authResult instanceof \Throwable) {
            throw $this->authResult;
        }
        return $this->authResult;
    }

    public function windowSize()
    {
        return $this->windowSize;
    }

    public function disconnect()
    {
        $this->session = null;
        return $this;
    }
}
