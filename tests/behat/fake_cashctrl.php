<?php

/**
 * Stand-in server for CashCtrl for the browser tests (bin/behat_ui.sh starts it on port 8082). The contacts are
 * kept in a file in the temporary directory; `/reset` empties it.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/autoload.php';
require dirname(__DIR__) . '/unit/Fake/FakeCashCtrl.php';

$file = sys_get_temp_dir() . '/clubhuesli-fake-cashctrl.ser';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/reset') {
    @unlink($file);

    return true;
}

$fake = new Clubhuesli\Tests\Fake\FakeCashCtrl();
if (is_file($file)) {
    [$fake->contacts, $fake->nextId] = unserialize((string) file_get_contents($file));
}
[$status, $body] = $fake->send($_SERVER['REQUEST_METHOD'], (string) preg_replace('#^/api/v1/#', '', $path), $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET);
file_put_contents($file, serialize([$fake->contacts, $fake->nextId]));

http_response_code($status);
header('Content-Type: application/json');
echo $body;

return true;
