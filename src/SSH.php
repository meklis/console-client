<?php

namespace Meklis\Network\Console;

use Meklis\Network\Console\Helpers\HelperInterface;

class SSH extends AbstractConsole
{
    protected $session = null;
    protected $connection = null;
    protected $windowSize = null;
    protected $readAhead = '';

    public function __construct($timeout = null, $stream_timeout = null)
    {
        $this->enableCatchErrors();
        parent::__construct($timeout, $stream_timeout);
    }

    public function connect($host, $port = 22, HelperInterface $helper = null)
    {
        if ($helper) {
            $helper->setConnectionType("ssh");
            $this->helper = $helper;
        }

        $this->host = $host;
        $this->port = $port;
        // check if we need to convert host to IP
        if (!preg_match('/([0-9]{1,3}\\.){3,3}[0-9]{1,3}/', $this->host)) {
            $ip = gethostbyname($this->host);

            if ($this->host == $ip) {
                throw new \Exception("Cannot resolve $this->host");
            } else {
                $this->host = $ip;
            }
        }
        $originalConnectionTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', 5);
        $methods = [
            'hostkey' => 'ssh-ed25519,rsa-sha2-512,rsa-sha2-256,ssh-rsa,ssh-dss',
            'kex' => 'curve25519-sha256,curve25519-sha256@libssh.org,diffie-hellman-group-exchange-sha256,diffie-hellman-group14-sha256,diffie-hellman-group1-sha1,diffie-hellman-group14-sha1,diffie-hellman-group-exchange-sha1',
            'client_to_server' => [
                'crypt' => 'aes256-ctr,aes192-ctr,aes128-ctr,aes256-cbc,aes192-cbc,aes128-cbc,3des-cbc,blowfish-cbc,cast128-cbc,arcfour,arcfour128,none',
                'comp' => 'none'],
            'server_to_client' => [
                'crypt' => 'aes256-ctr,aes192-ctr,aes128-ctr,aes256-cbc,aes192-cbc,aes128-cbc,3des-cbc,blowfish-cbc,cast128-cbc,arcfour,arcfour128,none',
                'comp' => 'none']];

        $ssh = ssh2_connect($this->host, $this->port, $methods);
        if (!$ssh) {
            throw new \Exception("Error connect");
        }
        ini_set('default_socket_timeout', $originalConnectionTimeout);
        if ($this->helper->getEol()) {
            $this->eol = $this->helper->getEol();
        }
        if ($this->helper->getPrompt()) {
            $this->prompt = $this->helper->getPrompt();
        }
        if ($this->helper->isEnableMagicControl()) {
            $this->enableMagicControl = $this->helper->isEnableMagicControl();
        }

        $this->connection = $ssh;
        return $this;
    }

    function login($username, $password)
    {
        if ($sizes = $this->windowSize ?: $this->helper->getWindowSize()) {
            $wide = $sizes[0];
            $high = $sizes[1];
            $sizeType = SSH2_TERM_UNIT_CHARS;
        } else {
            $wide = null;
            $high = null;
            $sizeType = null;
        }

        try {
            $authorized = $this->authPassword($username, $password);
        } catch (\ErrorException $e) {
            if (strpos($e->getMessage(), 'Authentication failed') === false) {
                throw $e;
            }
            $authorized = false;
        }
        if (!$authorized) {
            throw new \Exception("Login or password is incorrect");
        }
        $this->session = ssh2_shell($this->connection, null, null, $wide, $high, $sizeType);

        try {
            $this->waitPrompt( );
            if ($this->helper->isDoubleLoginPrompt()) {
                try {
                    $this->waitPrompt('', 0.2);
                } catch (\Exception $e) {
                }
            }
        } catch (\Exception $e) {
            throw new \Exception("Login failed. ({$e->getMessage()})");
        }
        return $this->runAfterLoginCommands($password);
    }

    protected function authPassword($username, $password)
    {
        return ssh2_auth_password($this->connection, $username, $password);
    }

    /**
     * @param HelperInterface $helper
     * @return $this
     */
    function setDeviceHelper(HelperInterface $helper)
    {
        $this->helper = $helper;
        if ($this->helper->getEol()) {
            $this->eol = $this->helper->getEol();
        }
        if ($this->helper->getPrompt()) {
            $this->prompt = $this->helper->getPrompt();
        }
        $this->enableMagicControl = $this->helper->isEnableMagicControl();
        $this->helper->setConnectionType("ssh");
        return $this;
    }

    /**
     * Closes IP socket
     *
     * @return $this
     * @throws \Exception
     */
    public function disconnect()
    {
        if ($this->session) {
            $this->runBeforeLogountCommands();
            if (!fclose($this->session)) {
                throw new \Exception("Error while closing telnet socket");
            }
            $this->session = null;
        }
        if ($this->connection) {
            ssh2_disconnect($this->connection);
        }
        return $this;
    }

    /**
     * Terminal size for the shell opened by login()
     *
     * @param $wide
     * @param $high
     * @return $this
     * @throws \Exception
     */
    public function setWindowSize($wide = 80, $high = 40)
    {
        // ext-ssh2 cannot resize an already opened shell
        if ($this->session) {
            throw new \Exception("Window size must be set before login()");
        }
        $this->windowSize = [(int)$wide, (int)$high];
        return $this;
    }

    /**
     * Gets character from the socket
     *
     * @return string $c character string
     */
    protected function getc($timeoutSec = null)
    {
        if ($this->readAhead !== '') {
            $c = $this->readAhead;
            $this->readAhead = '';
            return $c;
        }
        if($timeoutSec) {
            $ts = $timeoutSec;
        } else {
            $ts = $this->stream_timeout_sec;
        }

        $until_t = microtime(true) + $ts;
        $this->applyStreamTimeout($this->session, $ts);
        TRY_READ:
        $c = fread($this->session, 1024);
        if (!$c && microtime(true) <= $until_t) {
            usleep(100);
            goto TRY_READ;
        }
        $this->global_buffer->fwrite($c);
        return $c;
    }


    protected function hasIncomingData($timeout)
    {
        // ssh2 channels are not select()able: keep the read chunk for the next getc()
        if ($this->readAhead === '') {
            $c = $this->getc($timeout);
            $this->readAhead = ($c === false) ? '' : $c;
        }
        return $this->readAhead !== '';
    }

    /**
     * @param $prompt
     * @param $timout
     * @return $this|null
     * @throws \Exception
     */
    protected function readTo($prompt, $timeout = null)
    {
        if (!$this->session) {
            throw new \Exception("SSH connection closed");
        }

        // clear the buffer
        $this->clearBuffer();

        $until_t = time() + $this->timeout;

        if($this->helper->getWaitingResponseTimeout()) {
            $timeout = $this->helper->getWaitingResponseTimeout();
            $prompt = '';
        }

        do {
            // time's up (loop can be exited at end or through continue!)
            if (time() > $until_t) {
                throw new \Exception("Couldn't find the requested : '$prompt' within {$this->timeout} seconds");
            }

            $c = $this->getc($timeout);
            if ($c === false) {
                if (empty($prompt) && !$this->detectPagination()) {
                    return $this;
                }
            }

            // Interpreted As Command
            if ($c == $this->IAC) {
                if ($this->negotiateSSHOptions()) {
                    continue;
                }
            }

            // append current char to global buffer
            $this->buffer .= $c;

            $latestBytes = $this->removeNotASCIISymbols(substr($this->buffer, -70));
            if($this->detectPagination()) {
                continue;
            }
            // we've encountered the prompt. Break out of the loop
            if (!empty($prompt) && preg_match("/{$prompt}/m", trim($latestBytes)) && $this->isSilentAfterPrompt()) {
                return $this;
            }

        } while ($c != $this->NULL || $c != $this->DC1);
        return null;
    }

    function detectPagination()
    {
        $latestBytes = $this->removeNotASCIISymbols(substr($this->buffer, -70));
        if ($this->helper->getPaginationDetect()) {
            if (preg_match($this->helper->getPaginationDetect(), $latestBytes)) {
                if (fwrite($this->session, "\n") === false) {
                    throw new \Exception("Error writing to session");
                }
                $this->buffer = preg_replace($this->helper->getPaginationDetect(), "\n", $this->buffer);
                return true;
            }
        }
        return false;
    }

    /**
     * Write to console
     *
     * @param $buffer
     * @param $add_newline
     * @return $this
     * @throws \Exception
     */
    public function write($buffer, $add_newline = true)
    {
        if ($this->session === null) {
            throw new \Exception("Meklis\Network\Console\SSH connection closed! Check you call method connect() before any calling");
        }
        // clear buffer from last command
        $this->clearBuffer();

        if ($add_newline == true) {
            $buffer .= $this->eol;
        }

        try {
            $this->global_buffer->fwrite($buffer);
        } catch (\Throwable $e) {
        }


        if (fwrite($this->session, $buffer) === false) {
            throw new \Exception("Error writing to session");
        }

        return $this;
    }

    protected function negotiateSSHOptions()
    {
        if (!$this->enableMagicControl) return $this;

        $c = $this->getc();
        if ($c != $this->IAC) {
            if (($c == $this->DO) || ($c == $this->DONT)) {
                $opt = $this->getc();
                fwrite($this->session, $this->IAC . $this->WONT . $opt);
            } else if (($c == $this->WILL) || ($c == $this->WONT)) {
                $opt = $this->getc();
                fwrite($this->session, $this->IAC . $this->DONT . $opt);
            } else {
                throw new \Exception('Error: unknown control character ' . ord($c));
            }
        } else {
            throw new \Exception('Error: Something Wicked Happened');
        }

        return $this;
    }

    function enableCatchErrors()
    {
        set_error_handler(function ($errno, $errstr, $errfile, $errline) {
            throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
        });
    }
}