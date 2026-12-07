<?php

namespace Meklis\Network\Console\Helpers;

class Arista extends DefaultHelper
{
    //protected $userPrompt = 'Username:';
    //protected $passwordPrompt = 'Password:';
    protected $prompt = '^[A-Za-z0-9_-]{1,}[>#] ?\z';
    protected $afterLoginCommands = [
        'terminal length 0',
        'terminal width 1024',
    ];
    protected $beforeLogoutCommands = [];
    protected $eol = "\n";
    protected $doubleLoginPrompt = false;
    protected $enableMagicControl = true;
    protected $windowSize = null;
}
