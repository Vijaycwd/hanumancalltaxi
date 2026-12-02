<?php

$autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Install Composer dependencies first with: composer install\n");
    exit(1);
}
require_once $autoload;

$keys = \Minishlink\WebPush\VAPID::createVapidKeys();
echo 'HCT_VAPID_PUBLIC_KEY=' . $keys['publicKey'] . PHP_EOL;
echo 'HCT_VAPID_PRIVATE_KEY=' . $keys['privateKey'] . PHP_EOL;
echo 'HCT_VAPID_SUBJECT=mailto:your-email@example.com' . PHP_EOL;
