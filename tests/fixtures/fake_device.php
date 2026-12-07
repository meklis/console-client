<?php
// Scripted telnet device: argv = userPrompt passwordPrompt failMessage prompt
[, $userPrompt, $passwordPrompt, $failMessage, $prompt] = $argv;

$server = stream_socket_server('tcp://127.0.0.1:0');
echo explode(':', stream_socket_get_name($server, false))[1], "\n";
fflush(STDOUT);

$client = stream_socket_accept($server, 10);
fwrite($client, "Welcome\r\n{$userPrompt} ");
fgets($client);
fwrite($client, "{$passwordPrompt} ");
$password = trim(fgets($client));

if ($password !== 'good') {
    fwrite($client, "\r\n{$failMessage}\r\n{$userPrompt} ");
    fgets($client);
    exit;
}
fwrite($client, "\r\n#####\r\n  REGION 142\r\n#####\r\n{$prompt}");
while (($line = fgets($client)) !== false) {
    fwrite($client, trim($line) . "\r\nresult\r\n{$prompt}");
}
