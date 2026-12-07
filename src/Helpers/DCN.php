<?php

namespace Meklis\Network\Console\Helpers;

class DCN extends DefaultHelper
{
    protected $userPrompt = 'ogin:';
    protected $passwordPrompt = 'Password:';
    protected $prompt = '^[A-Za-z0-9_-]{1,}[>#] ?\z';
    protected $afterLoginCommands = [
        'terminal length 0',
    ];
    protected $beforeLogoutCommands = [];
    protected $eol = "\n";
    protected $doubleLoginPrompt = false;
    protected $enableMagicControl = true;
    protected $windowSize = null;
}
