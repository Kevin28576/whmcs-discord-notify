<?php

namespace DiscordNotify;

use Throwable;
use WHMCS\Database\Capsule;

class Notifier
{
    const QUEUE = 'mod_discordnotify_queue';
    const SETTINGS = 'mod_discordnotify_settings';
    const MAX_ATTEMPTS = 12;

    /** @var callable|null 測試用，取代實際連線。 */
    public static $transport = null;
    private static bool $scheduled = false;
    private static ?array $settings = null;

    public static function settings(bool $refresh = false): array
    {
        if (self::$settings === null || $refresh) {
            self::$settings = [];
            foreach (Capsule::connection()->select('SELECT name, value FROM ' . self::SETTINGS) as $row) {
                self::$settings[$row->name] = (string) $row->value;
            }
        }

        return self::$settings;
    }

    public static function set(string $name, string $value): void
    {
        Capsule::connection()->statement('REPLACE INTO ' . self::SETTINGS . ' (name, value) VALUES (?, ?)', [$name, $value]);
        self::$settings = null;
    }

    public static function validWebhook(string $url): bool
    {
        return (bool) preg_match('~^https://(?:(?:ptb|canary)\.)?(?:discord|discordapp)\.com/api/(?:v\d+/)?webhooks/\d+/[\w-]+$~D', $url);
    }

    /** 群組沒有專用的 Webhook 時使用共用的。 */
    public static function webhook(string $group): string
    {
        $settings = self::settings();
        foreach (["webhook_{$group}", 'webhook_default'] as $key) {
            if (($settings[$key] ?? '') !== '') {
                $url = (string) \decrypt($settings[$key]);
                if (self::validWebhook($url)) {
                    return $url;
                }
            }
        }

        return '';
    }

    /** 顯示選項，預設開啟。 */
    public static function option(string $name): bool
    {
        return (self::settings()[$name] ?? '1') === '1';
    }

    public static function enabled(string $id): bool
    {
        // 只記錄關閉的項目，更新後新增的通知預設開啟。
        return !in_array($id, explode(',', self::settings()['disabled'] ?? ''), true);
    }

    /** 這次請求中已排入、還沒送出的收款通知。帳單接著付清時併入付款通知，不重複發送。 */
    private static array $receipts = [];

    /** 由 hook 呼叫。任何錯誤都不能影響 WHMCS 原本的流程。 */
    public static function handle(string $id, $vars): void
    {
        try {
            $event = Events::all()[$id];
            if (!self::enabled($id) || self::webhook($event['group']) === '') {
                return;
            }
            $fields = ($event['build'])(is_array($vars) ? $vars : []);
            if ($fields === null) {
                return;
            }
            $link = $fields['_link'] ?? '';
            $receipt = $id === 'InvoicePaid' ? self::$receipts[$link] ?? null : null;
            if ($receipt) {
                // 分次付款時，最後一筆的金額和帳單金額不同，另外列出。
                $fields += ['本次收款' => $receipt['amount'] === ($fields['帳單金額'] ?? '') ? '' : $receipt['amount'], '交易編號' => $receipt['transid']];
            }
            $row = self::queue($event['group'], self::embed($event, $fields), (bool) $event['urgent']);
            if ($receipt) {
                Capsule::connection()->delete('DELETE FROM ' . self::QUEUE . ' WHERE id = ?', [$receipt['row']]);
                unset(self::$receipts[$link]);
            } elseif ($id === 'AddTransaction' && $fields['_subject'] === '已收款' && $fields['帳單編號'] !== '') {
                self::$receipts[$link] = ['row' => $row, 'amount' => $fields['金額'], 'transid' => $fields['交易編號']];
            }
        } catch (Throwable $e) {
            self::recordError("{$id}：" . $e->getMessage());
        }
    }

    /** 同一件事在指定秒數內是否已經通知過。只保留雜湊與時間。 */
    public static function repeated(string $key, int $seconds): bool
    {
        $now = time();
        $seen = array_filter((array) json_decode(self::settings(true)['recent'] ?? '', true), static fn ($until) => is_int($until) && $until > $now);
        $hash = substr(hash('sha256', $key), 0, 16);
        if (isset($seen[$hash])) {
            return true;
        }
        $seen[$hash] = $now + $seconds;
        self::set('recent', json_encode(array_slice($seen, -1000, null, true)));

        return false;
    }

    /** 需要一眼看到的欄位，集中在標題下方並套用文字顏色。 */
    private const HIGHLIGHT = ['訂單金額', '帳單金額', '退款金額', '金額', '佣金', '付款狀態', '帳單狀態', '服務狀態', '狀態', '優先順序', '結果', '原因'];

    // 文字顏色（RGB）。Discord 內建的基本色在部分主題會太暗，所以使用自訂色；空字串為預設文字色。
    private const DANGER = '255;133;148';
    private const TEXT_COLORS = [
        '94;214;190' => ['已付款', '啟用', '已完成', '已接受', '已發布', '已解決', '已回覆', '低'],
        '128;172;255' => ['開啟', '處理中', '已送出', '已排程'],
        '247;190;104' => ['未付款', '待處理', '等待款項確認', '中', '客戶已回覆', '保留中', '已回報', '調查中'],
        self::DANGER => ['已暫停', '已終止', '詐騙', '催收中', '已逾期', '高', '緊急', '中斷'],
        '' => ['已取消', '已關閉', '已退款', '已失效', '未成交', '草稿', '未發布'],
    ];

    /** 將重點欄位移到上色區塊，並從一般欄位移除。 */
    private static function highlight(array &$fields): string
    {
        $lines = [];
        foreach (self::option('show_color') ? self::HIGHLIGHT : [] as $name) {
            // 程式碼區塊不需要跳脫字元；移除控制字元與反引號，避免內容跳出區塊。
            $value = preg_replace('/\\\\(.)/u', '$1', (string) ($fields[$name] ?? ''));
            $value = mb_substr(trim(str_replace('`', "'", preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value))), 0, 300);
            if ($value === '') {
                continue;
            }
            unset($fields[$name]);
            $color = $name === '原因' ? self::DANGER : '';
            $bold = !in_array($value, self::TEXT_COLORS[''], true);
            foreach (self::TEXT_COLORS as $code => $words) {
                if (in_array($value, $words, true)) {
                    $color = $code;
                }
            }
            // 標籤以全形空白補到四個字，讓內容對齊。
            $label = $name . str_repeat('　', max(0, 4 - mb_strlen($name)));
            $lines[] = "{$label}  " . ($bold ? "\x1b[1m" : '') . ($color !== '' ? "\x1b[38;2;{$color}m" : '') . $value . ($bold ? "\x1b[0m" : '');
        }

        return $lines ? "```ansi\n" . implode("\n", $lines) . "\n```" : '';
    }

    /** 第一行是通知類型，第二行是可點擊的標題，下面是上色的重點與分欄資料，最後是時間。 */
    public static function embed(array $event, array $fields): array
    {
        $special = ['_subject' => '', '_description' => '', '_link' => '', '_wide' => []];
        $meta = array_intersect_key($fields, $special) + $special;
        $fields = array_diff_key($fields, $special);

        // 標題用到的欄位不再重複列出。
        $title = preg_replace_callback('/\{([^}]+)\}/u', function (array $match) use ($meta, &$fields): string {
            if ($match[1] === 'subject') {
                return (string) $meta['_subject'];
            }
            $value = (string) ($fields[$match[1]] ?? '');
            unset($fields[$match[1]]);

            return $value;
        }, $event['title']);
        $title = str_replace('」 ', '」', trim(preg_replace('/\s+/u', ' ', $title), ' -'));

        $embed = [
            'author' => ['name' => $event['notice']],
            'title' => mb_substr($title !== '' ? $title : $event['label'], 0, 250),
            'color' => $event['color'],
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'fields' => [],
        ];
        $description = trim(self::highlight($fields) . "\n" . $meta['_description']);
        if ($description !== '') {
            $embed['description'] = $description;
        }
        foreach ($fields as $name => $value) {
            if (trim((string) $value) !== '') {
                $embed['fields'][] = ['name' => $name, 'value' => mb_substr((string) $value, 0, 500), 'inline' => mb_strlen((string) $value) <= 60];
            }
        }
        foreach ($meta['_wide'] as $name => $value) {
            if (trim($value) !== '') {
                $embed['fields'][] = ['name' => $name, 'value' => mb_substr($value, 0, 500), 'inline' => false];
            }
        }
        $base = $meta['_link'] !== '' ? self::adminUrl() : '';
        if ($base !== '') {
            $embed['url'] = $base . $meta['_link'];
        }

        return $embed;
    }

    private static function adminUrl(): string
    {
        $row = Capsule::connection()->select("SELECT value FROM tblconfiguration WHERE setting = 'SystemURL'")[0] ?? null;
        $url = rtrim((string) ($row->value ?? ''), '/');
        $folder = method_exists('App', 'get_admin_folder_name') ? (string) \App::get_admin_folder_name() : 'admin';

        return str_starts_with($url, 'http') ? "{$url}/{$folder}/" : '';
    }

    public static function queue(string $group, array $embed, bool $urgent): int
    {
        Capsule::connection()->insert(
            'INSERT INTO ' . self::QUEUE . ' (grp, payload, urgent, attempts, next_attempt, created) VALUES (?, ?, ?, 0, 0, ?)',
            [$group, json_encode($embed, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int) $urgent, time()]
        );
        if (!self::$scheduled) {
            self::$scheduled = true;
            register_shutdown_function(static function (): void {
                // 先把頁面送給使用者，再連線到 Discord。工作階段也要先關閉，否則使用者的下一頁會等到這裡結束。
                session_write_close();
                foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $finish) {
                    if (function_exists($finish)) {
                        $finish();
                        break;
                    }
                }
                self::flush(3);
            });
        }

        return (int) Capsule::connection()->getPdo()->lastInsertId();
    }

    /** 送出佇列中的通知。沒送成功的留在佇列，由 WHMCS 排程補送。 */
    public static function flush(int $maxMessages = 20): int
    {
        $sent = 0;
        $locked = false;
        try {
            $db = Capsule::connection();
            $locked = (int) ($db->select("SELECT GET_LOCK('discordnotify', 0) AS l")[0]->l ?? 0) === 1;
            if (!$locked) {
                return 0;
            }
            $rows = $db->select('SELECT id, grp, payload, urgent, attempts FROM ' . self::QUEUE . ' WHERE next_attempt <= ? ORDER BY id LIMIT 200', [time()]);
            foreach (self::batches($rows) as [$url, $batch]) {
                if ($maxMessages-- <= 0) {
                    break;
                }
                $sent += self::deliver($url, $batch);
            }
            $db->delete('DELETE FROM ' . self::QUEUE . ' WHERE attempts >= ? OR created < ?', [self::MAX_ATTEMPTS, time() - 7 * 86400]);
        } catch (Throwable $e) {
            self::recordError($e->getMessage());
        } finally {
            if ($locked) {
                try {
                    Capsule::connection()->select("SELECT RELEASE_LOCK('discordnotify') AS l");
                } catch (Throwable) {
                }
            }
        }

        return $sent;
    }

    /** 同一個頻道的通知合併傳送，符合 Discord 每則 10 個區塊、6000 字的上限。
     * Discord 會把同一則訊息中連結相同的區塊合併，只顯示第一個，所以連結相同時分開傳送。 */
    private static function batches(array $rows): array
    {
        $batches = [];
        $open = [];
        foreach ($rows as $row) {
            $url = self::webhook($row->grp);
            if ($url === '') {
                continue;
            }
            $length = mb_strlen($row->payload);
            $link = json_decode($row->payload, true)['url'] ?? '';
            $index = $open[$url] ?? null;
            if ($index === null || count($batches[$index][1]) >= 10 || $batches[$index][2] + $length > 5500 || ($link !== '' && isset($batches[$index][3][$link]))) {
                $index = $open[$url] = count($batches);
                $batches[] = [$url, [], 0, []];
            }
            $batches[$index][1][] = $row;
            $batches[$index][2] += $length;
            $batches[$index][3][$link] = true;
        }

        return $batches;
    }

    private static function deliver(string $url, array $rows): int
    {
        $db = Capsule::connection();
        $ids = array_map(fn ($row) => (int) $row->id, $rows);
        $in = implode(',', $ids);
        [$status, $body] = self::send($url, array_map(fn ($row) => json_decode($row->payload, true), $rows), (bool) array_filter($rows, fn ($row) => (int) $row->urgent));

        if ($status >= 200 && $status < 300) {
            $db->delete('DELETE FROM ' . self::QUEUE . " WHERE id IN ({$in})");
            self::set('last_success', (string) time());

            return count($rows);
        }
        if ($status === 429) {
            $wait = max(1, (int) ceil((float) (json_decode($body, true)['retry_after'] ?? 60)));
            $db->update('UPDATE ' . self::QUEUE . " SET next_attempt = ? WHERE id IN ({$in})", [time() + min($wait, 3600)]);

            return 0;
        }
        if ($status === 400 && count($rows) > 1) {
            // 其中一則格式有問題時分開傳送，不影響其他通知。
            return array_sum(array_map(fn ($row) => self::deliver($url, [$row]), $rows));
        }
        self::recordError(match (true) {
            $status === 0 => '無法連線至 Discord，系統稍後會重試。',
            $status === 401, $status === 404 => 'Webhook 已失效，請在 Discord 重新建立並更新設定。',
            default => "Discord 回傳錯誤 {$status}。",
        });
        if ($status === 400) {
            $db->delete('DELETE FROM ' . self::QUEUE . " WHERE id IN ({$in})");

            return 0;
        }
        foreach ($rows as $row) {
            $db->update('UPDATE ' . self::QUEUE . ' SET attempts = attempts + 1, next_attempt = ? WHERE id = ?', [time() + min(3600, 60 * 2 ** (int) $row->attempts), (int) $row->id]);
        }

        return 0;
    }

    /** @return array{0: int, 1: string} HTTP 狀態碼與回應，連線失敗時狀態碼為 0 */
    public static function send(string $url, array $embeds, bool $urgent = false): array
    {
        $message = ['username' => '客戶中心通知', 'embeds' => $embeds, 'allowed_mentions' => ['parse' => []]];
        $role = self::settings()['role'] ?? '';
        if ($urgent && preg_match('/^\d{15,22}$/', $role)) {
            $message['content'] = "<@&{$role}>";
            $message['allowed_mentions'] = ['parse' => [], 'roles' => [$role]];
        }
        $json = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (self::$transport) {
            return (self::$transport)($url, $json);
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($curl);

        return [$body === false ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) $body];
    }

    public static function recordError(string $message): void
    {
        try {
            // 錯誤訊息不可包含 Webhook 網址。
            $message = preg_replace('~https?://\S+~', '（網址已隱藏）', $message);
            self::set('last_error', date('Y-m-d H:i:s') . ' ' . mb_substr($message, 0, 300));
        } catch (Throwable) {
        }
    }
}
