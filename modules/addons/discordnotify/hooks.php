<?php

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Events.php';
require_once __DIR__ . '/lib/Notifier.php';

foreach (\DiscordNotify\Events::all() as $id => $event) {
    // 不回傳任何值，避免影響 WHMCS 或其他模組。
    add_hook($event['hook'], 99, static function ($vars = []) use ($id): void {
        \DiscordNotify\Notifier::handle($id, $vars);
    });
}

add_hook('AfterCronJob', 99, static function (): void {
    \DiscordNotify\Notifier::flush();
});
