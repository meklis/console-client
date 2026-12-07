<?php

namespace Meklis\Network\Console;

use Meklis\Network\Console\Helpers\HelperInterface;

/**
 * Telnet class
 *
 * Used to execute remote commands via telnet connection
 * Usess sockets functions and fgetc() to process result
 *
 * All methods throw Exceptions on error
 */
class Telnet extends AbstractConsole implements ConsoleInterface
{
    protected $socket = null;
    protected $tcpSocket = null;

    public function connect($host, $port = 23, ?HelperInterface $helper = null)
    {
        if ($helper) {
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
        if ($this->helper->getEol()) {
            $this->eol = $this->helper->getEol();
        }
        if ($this->helper->getPrompt()) {
            $this->prompt = $this->helper->getPrompt();
        }
        $this->enableMagicControl = $this->helper->isEnableMagicControl();
        // attempt connection - suppress warnings
        $this->socket = @fsockopen($this->host, $this->port, $this->errno, $this->errstr, $this->timeout);
        if (!$this->socket) {
            throw new \Exception("Cannot connect to $this->host on port $this->port");
        }
        // TCP_QUICKACK is Linux-only; without it the client just works slower
        if (PHP_OS_FAMILY === 'Linux' && function_exists('socket_import_stream') && Env::bool('CONSOLE_CLIENT_TCP_QUICKACK', true)) {
            $this->tcpSocket = @socket_import_stream($this->socket) ?: null;
        }
        if ($sizes = $this->helper->getWindowSize()) {
            $this->setWindowSize($sizes[0], $sizes[1]);
        }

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
        if ($this->socket) {
            $this->runBeforeLogountCommands();
            if (!fclose($this->socket)) {
                throw new \Exception("Error while closing telnet socket");
            }
            $this->socket = null;
            $this->tcpSocket = null;
        }
        return $this;
    }

    /**
     * @param $wide
     * @param $high
     * @return $this
     * @throws \Exception
     */
    public function setWindowSize($wide = 80, $high = 40)
    {
        fwrite($this->socket, $this->IAC . $this->WILL . $this->NAWS);
        $c = $this->getc();
        if ($c != $this->IAC) {
            throw new \Exception('Error: unknown control character ' . ord($c));
        }
        $c = $this->getc();
        if ($c == $this->DONT || $c == $this->WONT) {
            throw new \Exception("Error: server refuses to use NAWS");
        } elseif ($c != $this->DO && $c != $this->WILL) {
            throw  new \Exception('Error: unknown control character ' . ord($c));
        }
        $size = str_replace($this->IAC, $this->IAC . $this->IAC, pack('nn', $wide, $high));
        fwrite($this->socket, $this->IAC . $this->SB . $this->NAWS . $size . $this->IAC . $this->SE);
        return $this;
    }

    /**
     * Attempts login to remote host.
     * This method is a wrapper for lower level private methods and should be
     * modified to reflect telnet implementation details like login/password
     * and line prompts. Defaults to standard unix non-root prompts
     *
     * @param string $username Username
     * @param string $password Password
     * @param string $host_type Type of destination host
     * @return $this
     * @throws \Exception
     */
    public function login($username, $password)
    {
        $incorrectCredentials = false;
        try {
            // username
            if (!empty($username)) {
                $this->setRegexPrompt($this->helper->getUserPrompt());
                $this->waitPrompt();
                $this->write(trim($username));
            }

            // password
            $this->setRegexPrompt($this->helper->getPasswordPrompt());
            $this->waitPrompt();
            $this->write(trim($password));

            $prompt = $this->helper->getPrompt();
            $this->setRegexPrompt($prompt);
            $loginPrompts = "{$this->helper->getUserPrompt()}|{$this->helper->getPasswordPrompt()}";
            $this->waitPrompt("(?:{$prompt})|(?:{$loginPrompts})");
            // device asks for credentials again instead of showing the prompt
            $lines = preg_split('/[\r\n]+/', trim($this->removeNotASCIISymbols($this->buffer)));
            $lastLine = trim(end($lines));
            $incorrectCredentials = !preg_match("/{$prompt}/", $lastLine)
                && preg_match("/(?:{$loginPrompts})\s*$/", $lastLine);
            if (!$incorrectCredentials && $this->helper->isDoubleLoginPrompt()) {
                try {
                    $this->waitPrompt('', 1);
                } catch (\Exception $e) {
                }
            }
        } catch (\Exception $e) {
            throw new \Exception("Login failed. {$e->getMessage()}");
        }
        if ($incorrectCredentials) {
            throw new \Exception("Login or password is incorrect");
        }
        $this->runAfterLoginCommands($password);

        return $this;
    }

    /**
     * Gets character from the socket
     *
     * @return string $c character string
     */
    protected function getc($timeoutSec = null)
    {
        if(!$timeoutSec) {
            $timeoutSec = $this->stream_timeout_sec;
        }
        $this->applyStreamTimeout($this->socket, $timeoutSec);
        $this->enableQuickAck();
        $c = fgetc($this->socket);
        try {
            $this->global_buffer->fwrite($c);
        } catch (\Throwable $e) {
        }
        return $c;
    }

    /**
     * Reads characters from the socket and adds them to command buffer.
     * Handles telnet control characters. Stops when prompt is ecountered.
     *
     */
    protected function readTo($prompt, $timeoutSec = null)
    {
        if (!$this->socket) {
            throw new \Exception("Telnet connection closed");
        }

        // clear the buffer
        $this->clearBuffer();
        $until_t = time() + $this->timeout;
        $eofDetected = 0;
        do {
            // time's up (loop can be exited at end or through continue!)
            if (time() > $until_t) {
                throw new \Exception("Couldn't find the requested : '$prompt' within {$this->timeout} seconds");
            }

            $c = $this->getc($timeoutSec);
            if ($c === false) {
                if (empty($prompt)) {
                    return $this;
                }
                $info = stream_get_meta_data($this->socket);
                if ($info['timed_out']) {
                    throw new \Exception("Stream timeout {$this->stream_timeout_sec}sec is reached :-(");
                }
                if ($this->helper->isIgnoreEOF()) {
                    usleep(1000);
                    $eofDetected++;
                    if ($eofDetected > 50000) {
                        throw new \Exception("Host {$this->host} send EOF within send all data");
                    }
                    continue;
                } else {
                    throw new \Exception("Couldn't find the requested : '" . $prompt . "', it was not in the data returned from server: " . $this->buffer);
                }
            }

            // Interpreted As Command
            if ($c == $this->IAC && $this->negotiateTelnetOptions()) {
                // recheck the prompt: negotiation right after it (Bdcom after 'Username:') fails the silence check
                $c = '';
            }

            // append current char to global buffer
            $this->buffer .= $c;
            $latestBytes = $this->removeNotASCIISymbols(substr($this->buffer, -70));
            if ($this->helper->getPaginationDetect()) {
                if (preg_match($this->helper->getPaginationDetect(), $latestBytes)) {
                    $this->buffer = preg_replace($this->helper->getPaginationDetect(), "\n", trim($this->buffer));
                    if (fwrite($this->socket, $this->eol) === false) {
                        throw new \Exception("Error writing to socket");
                    }
                    continue;
                }
            }

            // we've encountered the prompt. Break out of the loop
            if (!empty($prompt) && preg_match("/{$prompt}/m", trim($latestBytes)) && $this->isSilentAfterPrompt()) {
                return $this;
            }

        } while ($c != $this->NULL || $c != $this->DC1);
    }

    /**
     * Devices that wait for the ACK of the echo before sending the prompt
     * otherwise stall on Linux delayed ACK (~40ms per command)
     */
    protected function enableQuickAck()
    {
        // the flag is reset by the kernel, so set it before every read that reaches the socket
        if ($this->tcpSocket === null || stream_get_meta_data($this->socket)['unread_bytes'] > 0) {
            return;
        }
        if (!@socket_set_option($this->tcpSocket, 6, 12, 1)) { // SOL_TCP, TCP_QUICKACK
            $this->tcpSocket = null;
        }
    }

    protected function hasIncomingData($timeout)
    {
        // fgetc() reads from PHP's stream buffer, which select() does not see
        if (stream_get_meta_data($this->socket)['unread_bytes'] > 0) {
            return true;
        }
        $read = [$this->socket];
        $write = $except = null;
        $sec = (int)floor($timeout);
        return stream_select($read, $write, $except, $sec, (int)round(($timeout - $sec) * 1000000)) > 0;
    }

    /**
     * @param $buffer
     * @param $add_newline
     * @return $this
     * @throws \Exception
     */
    public function write($buffer, $add_newline = true)
    {
        if ($this->socket === null) {
            throw new \Exception("Telnet connection closed! Check you call method connect() before any calling");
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

        if (fwrite($this->socket, $buffer) === false) {
            throw new \Exception("Error writing to socket");
        }

        return $this;
    }

    /**
     * Telnet control character magic
     *
     * @return bool
     * @throws \Exception
     * @internal param string $command Character to check
     */
    protected function negotiateTelnetOptions()
    {
        if (!$this->enableMagicControl) return true;

        $c = $this->getc();
        if ($c != $this->IAC) {
            if (($c == $this->DO) || ($c == $this->DONT)) {
                $opt = $this->getc();
                fwrite($this->socket, $this->IAC . $this->WONT . $opt);
            } else if (($c == $this->WILL) || ($c == $this->WONT)) {
                $opt = $this->getc();
                fwrite($this->socket, $this->IAC . $this->DONT . $opt);
            } else {
                throw new \Exception('ErrorNegotiate: unknown control character ' . ord($c));
            }
        } else {
            throw new \Exception('ErrorNegotiate: Something Wicked Happened');
        }

        return true;
    }

}