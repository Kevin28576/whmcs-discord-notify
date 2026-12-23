<?php

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use DiscordNotify\Events;
use DiscordNotify\Notifier;
use WHMCS\Database\Capsule;

require_once __DIR__ . '/lib/Events.php';
require_once __DIR__ . '/lib/Notifier.php';

function discordnotify_config()
{
    return [
        'name' => 'Discord 員工通知',
        'description' => '將訂單、帳務、客服單、主機、客戶與系統事件傳送到員工的 Discord 頻道。',
        'version' => '1.3.2',
        'author' => 'Kevin28576',
        'language' => 'chinese',
        'fields' => [],
    ];
}

function discordnotify_activate()
{
    try {
        $db = Capsule::connection();
        $db->statement('CREATE TABLE IF NOT EXISTS ' . Notifier::SETTINGS . ' (name VARCHAR(64) NOT NULL PRIMARY KEY, value TEXT NOT NULL) DEFAULT CHARSET=utf8mb4');
        $db->statement('CREATE TABLE IF NOT EXISTS ' . Notifier::QUEUE . ' (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, grp VARCHAR(20) NOT NULL, payload MEDIUMTEXT NOT NULL, urgent TINYINT NOT NULL DEFAULT 0, attempts INT NOT NULL DEFAULT 0, next_attempt INT UNSIGNED NOT NULL DEFAULT 0, created INT UNSIGNED NOT NULL, KEY next_attempt (next_attempt)) DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) {
        return ['status' => 'error', 'description' => '建立資料表失敗：' . $e->getMessage()];
    }

    return ['status' => 'success', 'description' => '已啟用。請到「Addons → Discord 員工通知」填入 Webhook。'];
}

function discordnotify_deactivate()
{
    // 保留設定，重新啟用後不用再填一次；尚未送出的通知則清除。
    Capsule::connection()->statement('DELETE FROM ' . Notifier::QUEUE);

    return ['status' => 'success', 'description' => '已停用，設定仍保留。'];
}

function discordnotify_save(array $post): array
{
    $errors = [];
    foreach (['default' => '共用頻道'] + Events::GROUPS as $key => $label) {
        $url = trim((string) ($post['webhook'][$key] ?? ''));
        if (!empty($post['clear'][$key])) {
            Notifier::set("webhook_{$key}", '');
        } elseif ($url !== '') {
            if (Notifier::validWebhook($url)) {
                Notifier::set("webhook_{$key}", (string) encrypt($url));
            } else {
                $errors[] = "「{$label}」的 Webhook 網址格式不正確，沒有儲存。";
            }
        }
    }
    $role = trim((string) ($post['role'] ?? ''));
    if ($role === '' || preg_match('/^\d{15,22}$/', $role)) {
        Notifier::set('role', $role);
    } else {
        $errors[] = '身分組 ID 應為 15 到 22 位數字，沒有儲存。';
    }
    foreach (['show_email', 'show_message', 'show_color'] as $option) {
        Notifier::set($option, empty($post[$option]) ? '0' : '1');
    }
    $enabled = array_keys((array) ($post['event'] ?? []));
    Notifier::set('disabled', implode(',', array_diff(array_keys(Events::all()), $enabled)));

    return $errors;
}

/** 範例內容，讓測試通知的排版和實際通知相同。 */
function discordnotify_samples(): array
{
    $samples = [
        'AfterShoppingCartCheckout' => ['_subject' => '訂單 #1024', '_link' => 'orders.php', '客戶編號' => '#1001', '客戶 Email' => '||customer@example.com||', '訂單金額' => 'NT$689 TWD', '商品' => 'KVM 1', '付款方式' => '銀行轉帳', '付款狀態' => '未付款', '帳單編號' => '#2048'],
        'InvoicePaid' => ['_subject' => '帳單 #2048', '_link' => 'invoices.php', '客戶編號' => '#1001', '客戶 Email' => '||customer@example.com||', '帳單金額' => 'NT$689 TWD', '付款方式' => '銀行轉帳', '帳單狀態' => '已付款', '到期日' => date('Y-m-d')],
        'TicketOpen' => ['_subject' => '客服單 #ABC-123456', '_link' => 'supporttickets.php', '主旨' => '無法連線到主機', '_description' => '你好，我的主機從今天早上開始無法連線，麻煩協助確認。', '優先順序' => '中', '部門' => '技術支援', '狀態' => '開啟', '客戶編號' => '#1001', '客戶 Email' => '||customer@example.com||'],
        'InvoicePaymentReminder' => ['_subject' => '帳單 #2050', '_link' => 'invoices.php?status=Overdue', '客戶編號' => '#1002', '帳單金額' => 'NT$490 TWD', '提醒類型' => '第一次逾期通知'],
        'AfterModuleCreateFailed' => ['_subject' => '服務 #512', '_link' => 'clientsservices.php', '商品' => 'KVM 1', '客戶編號' => '#1001', '伺服器' => 'Hostinger', '原因' => '連線逾時，請稍後再試'],
    ];
    $embeds = [];
    foreach ($samples as $id => $fields) {
        $event = Events::all()[$id];
        $event['notice'] .= '（範例）';
        $embeds[] = Notifier::embed($event, $fields);
    }

    return $embeds;
}

function discordnotify_test(): array
{
    $messages = [];
    $done = [];
    foreach (Events::GROUPS as $group => $label) {
        $url = Notifier::webhook($group);
        if ($url === '' || isset($done[$url])) {
            continue;
        }
        $done[$url] = true;
        $names = implode('、', array_filter(array_map(fn ($g) => Notifier::webhook($g) === $url ? Events::GROUPS[$g] : '', array_keys(Events::GROUPS))));
        [$status] = Notifier::send($url, discordnotify_samples());
        $messages[] = [$status >= 200 && $status < 300, $status >= 200 && $status < 300 ? "範例通知已送出（{$names}）。" : ($status === 0 ? "連不到 Discord（{$names}）。" : "傳送失敗，Discord 回傳 {$status}（{$names}）。")];
    }

    return $messages ?: [[false, '還沒有設定 Webhook。']];
}

function discordnotify_output($vars)
{
    $e = fn ($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    $alerts = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        check_token('WHMCS.admin.default');
        if (($_POST['do'] ?? '') === 'test') {
            $alerts = discordnotify_test();
        } elseif (($_POST['do'] ?? '') === 'save') {
            $errors = discordnotify_save($_POST);
            $alerts = array_map(fn ($text) => [false, $text], $errors);
            $alerts[] = [true, $errors ? '其他設定已儲存。' : '設定已儲存。'];
        }
    }

    $settings = Notifier::settings(true);
    $waiting = (int) Capsule::connection()->select('SELECT COUNT(*) AS c FROM ' . Notifier::QUEUE)[0]->c;
    foreach ($alerts as [$ok, $text]) {
        echo '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . $e($text) . '</div>';
    }
    echo '<p>最後成功傳送：' . $e(empty($settings['last_success']) ? '還沒有' : date('Y-m-d H:i:s', (int) $settings['last_success']))
        . '　｜　等待傳送：' . $waiting . '　｜　最近的錯誤：' . $e($settings['last_error'] ?? '' ?: '沒有') . '</p>';

    $action = $e($vars['modulelink'] ?? 'addonmodules.php?module=discordnotify');
    $token = generate_token();
    echo "<form method=\"post\" action=\"{$action}\" autocomplete=\"off\">{$token}<input type=\"hidden\" name=\"do\" value=\"save\">";
    echo '<h2>傳送頻道</h2><p>只填「共用頻道」就能收到全部通知。想分開傳送時，再填下面各類別的 Webhook。儲存後不會顯示網址。</p><table class="form" width="100%" cellpadding="3">';
    foreach (['default' => '共用頻道'] + Events::GROUPS as $key => $label) {
        $set = ($settings["webhook_{$key}"] ?? '') !== '';
        $hint = $set ? '已設定，要更換時再填' : ($key === 'default' ? 'https://discord.com/api/webhooks/…' : '未設定，使用共用頻道');
        echo "<tr><td class=\"fieldlabel\" width=\"20%\">{$e($label)}</td><td class=\"fieldarea\"><input type=\"password\" autocomplete=\"new-password\" name=\"webhook[{$key}]\" class=\"form-control input-inline input-500\" placeholder=\"{$e($hint)}\">"
            . ($set ? " <label class=\"checkbox-inline\"><input type=\"checkbox\" name=\"clear[{$key}]\" value=\"1\"> 清除</label>" : '') . '</td></tr>';
    }
    echo '<tr><td class="fieldlabel">重要通知要標記的身分組 ID</td><td class="fieldarea"><input type="text" name="role" value="' . $e($settings['role'] ?? '') . '" class="form-control input-inline input-300" placeholder="選填"> 標有「重要」的通知會標記這個身分組。</td></tr>';
    foreach (['show_email' => ['客戶 Email', '在通知中顯示客戶 Email（預設遮住，點擊後才看得到）'], 'show_message' => ['內文摘要', '顯示客服單內文與取消原因的前 160 字，密碼與金鑰會自動遮住'], 'show_color' => ['文字顏色', '將金額、狀態、優先順序與失敗原因集中在標題下方並套用顏色']] as $option => [$label, $hint]) {
        echo "<tr><td class=\"fieldlabel\">{$e($label)}</td><td class=\"fieldarea\"><label class=\"checkbox-inline\"><input type=\"checkbox\" name=\"{$option}\" value=\"1\"" . (Notifier::option($option) ? ' checked' : '') . "> {$e($hint)}</label></td></tr>";
    }
    echo '</table>';

    echo '<h2>通知項目</h2>';
    foreach (Events::GROUPS as $group => $label) {
        echo "<fieldset class=\"dn-group\"><legend>{$e($label)} <small><a href=\"#\" data-dn=\"1\">全選</a>／<a href=\"#\" data-dn=\"0\">全部取消</a></small></legend><div class=\"row\">";
        foreach (Events::all() as $id => $event) {
            if ($event['group'] === $group) {
                echo '<div class="col-md-3 col-sm-6"><label style="font-weight:normal"><input type="checkbox" name="event[' . $e($id) . ']" value="1"' . (Notifier::enabled($id) ? ' checked' : '') . '> ' . $e($event['label'])
                    . ($event['urgent'] ? ' <span class="label label-danger">重要</span>' : '') . '</label></div>';
            }
        }
        echo '</div></fieldset><br>';
    }
    echo '<div class="btn-container"><button type="submit" class="btn btn-primary">儲存設定</button></div></form>';
    echo "<form method=\"post\" action=\"{$action}\">{$token}<input type=\"hidden\" name=\"do\" value=\"test\"><div class=\"btn-container\"><button type=\"submit\" class=\"btn btn-default\">傳送範例通知</button></div></form>";
    echo '<script>document.querySelectorAll("[data-dn]").forEach(function(a){a.addEventListener("click",function(e){e.preventDefault();a.closest("fieldset").querySelectorAll("input[type=checkbox]").forEach(function(c){c.checked=a.dataset.dn==="1"})})});</script>';
}
