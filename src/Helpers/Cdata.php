<?php

namespace Meklis\Network\Console\Helpers;

class Cdata extends DefaultHelper
{
    protected $prompt = '^[\w .\\\\\/-]{2,}(\(.*\))?[>#] ?\z';
    protected $userPrompt = 'name:';
    protected $passwordPrompt = 'assword:';
    protected $afterLoginCommands = [];
    protected $enableMagicControl = false;
    protected $eol = "\n";
    protected $beforeLogoutCommands = [];
    protected $paginationDetect = '/--More.*$/';

    public function isDoubleLoginPrompt(): bool
    {
        if ($this->connectionType === 'ssh') {
            return true;
        }
        return $this->doubleLoginPrompt;
    }
}