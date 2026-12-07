# Console-Client

PHP library for login/password connections to devices over Telnet and SSH.

## Install

```shell
composer require meklis/console-client
```

## Example

**SSH connection to ZTE devices**

```php
require __DIR__ . '/vendor/autoload.php';

$ssh = new \Meklis\Network\Console\SSH();
$ssh->setDeviceHelper(new \Meklis\Network\Console\Helpers\ZTE());
$ssh->connect("10.0.0.2", 2222); //Ip and custom port 
$ssh->login("login", "password"); 
echo $ssh->exec("show card");
```    

**Telnet connection to Dlink device**

```php
require __DIR__ . '/vendor/autoload.php';

$ssh = new \Meklis\Network\Console\Telnet();
$ssh->setDeviceHelper(new \Meklis\Network\Console\Helpers\Dlink());
$ssh->connect("10.0.0.1");
$ssh->login("login", "password");
echo $ssh->exec("show switch");
```

## Environment variables

Defaults can be set via environment. Explicit constructor arguments and setters take precedence.
An invalid value throws `InvalidArgumentException`.

| Variable | Default | Description |
|---|---|---|
| `CONSOLE_CLIENT_TIMEOUT` | `10` | Connection timeout, seconds |
| `CONSOLE_CLIENT_STREAM_TIMEOUT` | `1.0` | Read timeout, seconds (float) |
| `CONSOLE_CLIENT_PROMPT_SILENCE` | `0.01` | Silence after a prompt match before it is accepted, seconds; `0` disables the check |
| `CONSOLE_CLIENT_TCP_QUICKACK` | `1` | Telnet TCP_QUICKACK on Linux (`0`/`off` to disable) |

## Supported vendors

* Alcatel
* Alaxala
* Bdcom
* Cdata
* Dlink
* Dell
* Edgecore
* Foxgate
* Gcom
* Huawei
* Tp-link
* Ios
* ZTE
* Junos
* Linux
* Vsolution
* Xos

For adding own vendors you can create Helper extended from DefaultHelper and implement HelperInterface.

### Example of helper

```php
namespace Meklis\Network\Console\Helpers;

class Cdata extends DefaultHelper
{
    protected $prompt = 'OLT(.*?)[>#]';
    protected $userPrompt = 'ame:';
    protected $passwordPrompt = 'ord:';
    protected $afterLoginCommands = [];
    protected $beforeLogoutCommands = [];
    protected $windowSize = null;

    public function isDoubleLoginPrompt(): bool
    {
        if ($this->connectionType === 'ssh') {
            return true;
        }
        return $this->doubleLoginPrompt;
    }
}
```   

