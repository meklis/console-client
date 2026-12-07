<?php

namespace Meklis\Network\Console\Tests;

use Meklis\Network\Console\Helpers\Helpers;
use PHPUnit\Framework\TestCase;

class HelperPromptTest extends TestCase
{
    public function prompts()
    {
        return [
            ['default', 'switch#'],
            ['dlink', 'DES-3200-10:oper#'],
            ['dlink', 'DGS-1210-28/ME:4#'],
            ['bdcom', '10.44.120.200#'],
            ['cdata', '341_gpon_3417(config)#'],
            ['cdata', 'OLT(config)#'],
            ['cdata', 'OLT>'],
            ['cdata', '10.50.123.250(config)#'],
            ['cdata', 'FD1604S-B1(config-interface-gpon-0/1)#'],
            ['bdcom', 'sw-1.2_a\\b/c#'],
            ['cdata', 'olt-1.2_a\\b/c#'],
            ['cdata', 'olt-1.2_a\\b/c(config)#'],
            ['zte', 'zte-1.2_a\\b/c#'],
            ['huawei', '<sw-1.2_a\\b/c>'],
            ['huawei', '[sw-1.2_a\\b/c]'],
            ['huawei_ma', 'MA5800-1.2_a\\b/c#'],
            ['dell', '10.0.103.227>'],
            ['junos', 'lgrogansmt@10.20.1.1>'],
            ['xos', 'X670G2-paritet-09.2 >'],
            ['zte', 'kustarnuy_zte#'],
            ['arista', 'arista-34>'],
            ['huawei', '<HUAWEI>'],
            ['huawei_ma', 'MA5608T>'],
            ['eltex', 'MES2324#'],
            ['linux', 'user@host:~$'],
            ['raisecom', 'Raisecom#'],
            ['dell_emc_networking_os', 'OS10#'],
        ];
    }

    /**
     * @dataProvider prompts
     */
    public function testPromptMatchesOnlyAtTheEnd(string $helper, string $prompt)
    {
        $regex = '/' . Helpers::getByName($helper)->getPrompt() . '/m';
        foreach (["output\n{$prompt}", "output\n{$prompt} "] as $data) {
            $this->assertSame(1, preg_match($regex, $data), json_encode($data));
        }
        foreach (["{$prompt}\nshow version output", "output\n{$prompt}  ", "output\n{$prompt}\n"] as $data) {
            $this->assertSame(0, preg_match($regex, $data), json_encode($data));
        }
    }

    public function testCdataPromptIgnoresPagination()
    {
        $regex = '/' . Helpers::getByName('cdata')->getPrompt() . '/m';
        $this->assertSame(0, preg_match($regex, "line\n--More ( Press 'Q' to quit )--"));
    }

    public function testAllHelperPromptsAreAnchored()
    {
        $names = (new \ReflectionClass(Helpers::class))->getStaticProperties()['helpers'];
        foreach (array_keys($names) as $name) {
            $prompt = Helpers::getByName($name)->getPrompt();
            $this->assertStringEndsWith(' ?\z', $prompt, $name);
        }
    }
}
