<?php
// php tests/run.php：以 SQLite 與模擬的 Discord 測試，不會連到外部。
namespace WHMCS\Database {
    class Capsule {
        public static $pdo;
        public static function connection() { return new self; }
        private function q($sql, $b) { $s = self::$pdo->prepare($sql); $s->execute($b); return $s; }
        public function select($sql, $b = []) { return $this->q($sql, $b)->fetchAll(\PDO::FETCH_OBJ); }
        public function insert($sql, $b = []) { return (bool) $this->q($sql, $b); }
        public function update($sql, $b = []) { return $this->q($sql, $b)->rowCount(); }
        public function delete($sql, $b = []) { return $this->q($sql, $b)->rowCount(); }
        public function getPdo() { return self::$pdo; }
        public function statement($sql, $b = []) { return (bool) $this->q($sql, $b); }
    }
}
namespace {
    use DiscordNotify\{Events, Notifier};
    use WHMCS\Database\Capsule;
    define('WHMCS', true);
    error_reporting(E_ALL);
    set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException($m, 0, $n, $f, $l); });
    $GLOBALS['hooks'] = [];
    function add_hook($h, $p, $f) { $GLOBALS['hooks'][$h][] = $f; }
    function encrypt($s) { return 'ENC:' . strrev($s); }
    function decrypt($s) { return strrev(substr($s, 4)); }
    function generate_token() { return '<input type="hidden" name="token" value="t">'; }
    $GLOBALS['tokens'] = 0;
    function check_token($x) { $GLOBALS['tokens']++; }
    $pass = $fail = 0;
    function ok($c, $m) { global $pass, $fail; $c ? $pass++ : $fail++; if (!$c) echo "失敗：{$m}\n"; }

    $db = Capsule::$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $create = method_exists($db, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
    $lock = 1;
    $db->$create('GET_LOCK', function () use (&$lock) { return $lock; });
    $db->$create('RELEASE_LOCK', fn () => 1);
    foreach ([
        'mod_discordnotify_settings (name TEXT PRIMARY KEY, value TEXT)',
        'mod_discordnotify_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, grp TEXT, payload TEXT, urgent INT, attempts INT, next_attempt INT, created INT)',
        'tblconfiguration (setting TEXT, value TEXT)', 'tblcurrencies (id INT, prefix TEXT, suffix TEXT)', 'tblclients (id INT, currency INT, email TEXT)', 'tblusers (id INT, email TEXT)', 'tblinvoiceitems (id INT, invoiceid INT, description TEXT)',
        'tblorders (id INT, ordernum TEXT, userid INT, amount REAL, paymentmethod TEXT, invoiceid INT)', 'tblproducts (id INT, name TEXT)', 'tbladdons (id INT, name TEXT)',
        'tblhosting (id INT, orderid INT, packageid INT, userid INT, domainstatus TEXT, nextduedate TEXT, server INT, billingcycle TEXT, amount REAL)', 'tblhostingaddons (id INT, orderid INT, addonid INT)',
        'tblservers (id INT, name TEXT)', 'tblinvoices (id INT, userid INT, total REAL, status TEXT, paymentmethod TEXT, duedate TEXT)',
        'tbltickets (id INT, tid TEXT, did INT, userid INT, title TEXT, status TEXT, urgency TEXT)', 'tblticketdepartments (id INT, name TEXT)', 'tbladmins (id INT, username TEXT)',
        'tblpaymentgateways (gateway TEXT, setting TEXT, value TEXT)', 'tblupgrades (id INT, relid INT, type TEXT)', 'tblnetworkissues (id INT, title TEXT)',
    ] as $t) $db->exec("CREATE TABLE $t");
    foreach ([
        "tblconfiguration VALUES ('SystemURL','https://example.test/')", "tblcurrencies VALUES (1,'NT$','TWD')", "tblclients VALUES (7,1,'real_user@x.com')", "tblusers VALUES (9,'real_user@x.com')", "tblinvoiceitems VALUES (1,2001,'KVM 1 (2026/12/23 - 2027/01/22)')",
        "tblorders VALUES (1001,'998877',7,549,'banktransfer',2001)", "tblproducts VALUES (73,'KVM 1')", "tbladdons VALUES (59,'額外頻寬')",
        "tblhosting VALUES (1001,1001,73,7,'Active','2027-01-01',2,'Monthly',549)", 'tblhostingaddons VALUES (3,1001,59)', "tblservers VALUES (2,'Hostinger')",
        "tblinvoices VALUES (2001,7,549,'Paid','banktransfer','2027-01-01')", "tbltickets VALUES (4,'ABC-123',1,7,'無法登入 me@x.com **@everyone**','Open','High')",
        "tblticketdepartments VALUES (1,'技術支援')", "tbladmins VALUES (1,'Alex')", "tblpaymentgateways VALUES ('banktransfer','name','銀行轉帳')",
        "tblupgrades VALUES (1,1001,'package')", "tblnetworkissues VALUES (1,'維護')",
    ] as $i) $db->exec("INSERT INTO $i");
    $_SERVER['REMOTE_ADDR'] = '203.0.113.5';
    $dir = __DIR__ . '/../modules/addons/discordnotify';
    require "$dir/discordnotify.php";
    require "$dir/hooks.php";
    $fire = function ($h, $v = []) { foreach ($GLOBALS['hooks'][$h] as $f) ok($f($v) === null, "$h 不可回傳值"); };
    $queue = fn () => $db->query('SELECT * FROM mod_discordnotify_queue ORDER BY id')->fetchAll(PDO::FETCH_OBJ);
    $sent = [];
    $reply = [204, ''];
    Notifier::$transport = function ($u, $j) use (&$sent, &$reply) { $sent[] = [$u, json_decode($j, true)]; return is_callable($reply) ? $reply($u, $j) : $reply; };

    // 沒有設定 Webhook 時不做任何事
    $fire('InvoicePaid', ['invoiceid' => 2001]);
    ok(count($queue()) === 0, '未設定時不排入');

    // 設定
    $a = 'https://discord.com/api/webhooks/123456/abc-DEF_1';
    $b = 'https://discord.com/api/webhooks/999/zzz';
    foreach (['http://discord.com/api/webhooks/1/a', 'https://evil.com/api/webhooks/1/a', 'https://discord.com.evil.com/api/webhooks/1/a', "$a\n", "$a?x=1", 'https://discord.com@evil.com/api/webhooks/1/a'] as $bad) ok(!Notifier::validWebhook($bad), "拒絕 $bad");
    $all = array_fill_keys(array_keys(Events::all()), '1');
    ok(discordnotify_save(['webhook' => ['default' => $a], 'event' => $all, 'role' => '123456789012345678']) === [], '儲存');
    ok(count(discordnotify_save(['webhook' => ['default' => 'https://evil.com/x'], 'event' => $all, 'role' => 'x'])) === 2, '錯誤設定被拒絕');
    ok(Notifier::webhook('orders') === $a, '錯誤設定不會蓋掉原設定');
    ok(!str_contains(Notifier::settings()['webhook_default'], $a), 'Webhook 有加密');

    Notifier::set('show_email', '0'); Notifier::set('show_message', '0');
    // 每個事件都送一次，帶入假個資
    $pii = ['firstname' => 'PIINAME', 'lastname' => 'PIINAME', 'email' => 'pii@example.com', 'phonenumber' => '0911222333', 'address1' => 'PIIADDR', 'password' => 'PIIPASS', 'oldpassword' => 'PIIPASS', 'newpassword' => 'PIIPASS', 'message' => 'PIIBODY', 'data' => 'PIIDATA', 'notes' => 'PIINOTE'];
    $user = new stdClass; $user->id = 9; $user->email = 'pii@example.com';
    $vars = $pii + ['OrderID' => 1001, 'orderid' => 1001, 'orderId' => 1001, 'invoiceid' => 2001, 'invocieid' => 2001, 'userid' => 7, 'client_id' => 7, 'user_id' => 9, 'userId' => 9, 'clientId' => 7,
        'ticketid' => 4, 'ticketId' => 4, 'masterTicketId' => 4, 'newTicketID' => 4, 'serviceid' => 1001, 'relid' => 1001, 'id' => 1, 'addonid' => 59, 'upgradeid' => 1, 'adminid' => 1, 'adminId' => 1, 'admin' => 'Alex', 'adminname' => 'Alex',
        'pid' => 73, 'serverid' => 2, 'title' => '公告', 'published' => true, 'gateway' => 'banktransfer', 'result' => 'Success', 'amountin' => 549, 'amountout' => 0, 'amount' => 100, 'quoteid' => 1, 'status' => 'Open', 'priority' => 'High', 'deptid' => 1,
        'subject' => '主旨', 'type' => 'Immediate', 'reason' => 'PIIBODY', 'user' => $user, 'toUserID' => 7, 'fromUserID' => 8, 'affiliateId' => 1, 'commissionAmount' => 5, 'balance' => 10, 'olddata' => ['email' => 'old@example.com', 'firstname' => 'PIINAME'],
        'params' => ['serviceid' => 1001, 'password' => 'PIIPASS', 'serverpassword' => 'PIIPASS'], 'failureResponseMessage' => 'Failed for pii@example.com password: PIIPASS token=' . str_repeat('a1', 30)];
    foreach (Events::all() as $id => $event) {
        $db->exec('DELETE FROM mod_discordnotify_queue');
        $v = $vars;
        if ($id === 'TicketStatusChange') $v['status'] = 'On Hold';
        if ($id === 'AdminLoginFailed') $v['description'] = 'Failed Admin Login Attempt - Username: PIIPASS';
        if ($id === 'EmailFailed') $v['description'] = 'Email Sending Failed - connect error to pii@example.com';
        Notifier::handle($id, $v);
        $q = $queue();
        ok(count($q) === 1, "$id 有通知");
        if (!$q) continue;
        $p = json_decode($q[0]->payload, true);
        ok($p['author']['name'] === $event['notice'] && $p['title'] !== '' && !preg_match('/[{}]|  /', $p['title']), "$id 標題 {$p['title']}");
        ok(!preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $q[0]->payload), "$id 沒有 emoji");
        $titles[] = "{$p['author']['name']} | {$p['title']} | " . implode('、', array_column($p['fields'], 'name'));
        ok(!preg_match('/PII|pii@|real\\\\*_user|0911222333|old@example|me@x\.com|a1a1a1/', $q[0]->payload), "$id 不含個資：{$q[0]->payload}");
        ok(strlen(json_encode($p)) < 6000 && count($p['fields']) <= 25, "$id 長度");
        ok(!isset($p['url']) || str_starts_with($p['url'], 'https://example.test/admin/'), "$id 連結");
    }
    ok(($last = Notifier::settings(true)['last_error'] ?? '') === '', "沒有錯誤紀錄：$last");

    if (in_array('titles', $argv, true)) echo implode("\n", $titles), "\n";
    Notifier::set('show_email', '1'); Notifier::set('show_message', '1'); Notifier::set('show_color', '1');
    // 內容
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('AfterShoppingCartCheckout', ['OrderID' => 1001]);
    $p = $queue()[0]->payload;
    foreach (['KVM 1', '額外頻寬', 'NT$549 TWD', '銀行轉帳', '#2001', '#7'] as $t) ok(str_contains($p, $t), "訂單包含 $t");
    ok(json_decode($p, true)['fields'][1]['value'] === '||real\\_user@x.com||', '客戶 Email 點擊後顯示');
    $amount = new ReflectionMethod(Events::class, 'amount');
    foreach ([['689.00', '689'], [1689, '1,689'], ['5.50', '5.50'], ['0.00', '0'], ['NT$100.00 TWD', 'NT$100 TWD'], ['', '']] as [$in, $out]) ok($amount->invoke(null, $in) === $out, "金額 $in");
    $fire('TicketOpen', ['ticketid' => 4, 'message' => "你好 &amp;amp; 我的密碼是 Abc12345 謝謝"]);
    $t = json_decode($queue()[1]->payload, true);
    ok(str_contains($t['description'], '你好 & 我') && !str_contains($t['description'], 'Abc12345'), '內文摘要遮住密碼：' . $t['description']);
    ok(str_starts_with($t['title'], '客服單 #ABC-123 - 無法登入') && !in_array('主旨', array_column($t['fields'], 'name')), '客服單標題');
    ok(str_contains($queue()[1]->payload, '技術支援') && str_contains($queue()[1]->payload, '高'), '客服單');
    $fire('LogActivity', ['description' => 'Client modified']);
    $fire('ClientEdit', ['userid' => 7, 'email' => 'a@b.c', 'olddata' => ['email' => 'a@b.c']]);
    ok(count($queue()) === 2, '一般紀錄與沒有變動的修改不通知');
    Notifier::set('recent', '');
    foreach ([1, 2, 3] as $_) $fire('UserLogin', ['user' => $user]);
    ok(count($queue()) === 3, '短時間重複登入只通知一次');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.6'; $fire('UserLogin', ['user' => $user]); ok(count($queue()) === 4, '換 IP 會再通知');
    Notifier::set('recent', json_encode(array_map(fn () => time() - 1, json_decode(Notifier::settings(true)['recent'], true)))); $fire('UserLogin', ['user' => $user]); ok(count($queue()) === 5, '超過時間會再通知');
    ok(!str_contains(Notifier::settings(true)['recent'], '203.0.113'), '不保存 IP');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.5'; $db->exec('DELETE FROM mod_discordnotify_queue WHERE id NOT IN (SELECT id FROM mod_discordnotify_queue ORDER BY id LIMIT 2)');
    // 資料已不存在、或沒有參數時也不可出錯
    $sent = [];
    foreach (array_keys($GLOBALS['hooks']) as $h) $fire($h, []);
    ok((Notifier::settings(true)['last_error'] ?? '') === '', '空參數不出錯 ' . (Notifier::settings()['last_error'] ?? ''));

    // Discord 帳號連結（前面的測試沒有這張資料表，確認未安裝時正常）
    $db->exec('CREATE TABLE mod_discordlink_accounts (client_id INT, discord_id TEXT, username TEXT)');
    $db->exec("INSERT INTO mod_discordlink_accounts VALUES (7,'223456789012345678','a_b')");
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('InvoicePaid', ['invoiceid' => 2001]);
    ok(array_column(json_decode($queue()[0]->payload, true)['fields'], 'value', 'name')['Discord'] === '<@223456789012345678> a\\_b', '顯示已連結的 Discord');
    $fire('DiscordLinkConnected', ['userid' => 7, 'discordid' => '223456789012345678']);
    ok(json_decode($queue()[1]->payload, true)['title'] === '客戶 #7 已連結 Discord', '連結通知');
    $db->exec('DELETE FROM mod_discordlink_accounts');
    $fire('DiscordLinkDisconnected', ['userid' => 7, 'discordid' => '223456789012345678']);
    ok(str_contains($queue()[2]->payload, '<@223456789012345678>'), '取消連結通知');
    $db->exec('DELETE FROM mod_discordnotify_queue');

    // 文字顏色
    $colored = array_merge(...array_values((new ReflectionClassConstant(Notifier::class, 'TEXT_COLORS'))->getValue()));
    ok(array_diff(Events::STATUS, $colored) === [], '每種狀態都有顏色：' . implode('、', array_diff(Events::STATUS, $colored)));
    ok(count($colored) === count(array_unique($colored)), '狀態顏色不重複');
    $base = ['notice' => 'n', 'title' => '{subject}', 'label' => 'l', 'color' => 1];
    $excerpt = (new ReflectionMethod(Events::class, 'excerpt'))->getClosure(null);
    ok($excerpt("帳單編號：1\r\n匯款金額：NT\$100\n\n備註：  測試") === "帳單編號：1\n匯款金額：NT\$100\n備註： 測試", '摘要保留換行');
    ok(!str_contains($excerpt("密碼：\nAbc12345"), 'Abc12345'), '下一行的密碼也要遮住');
    ok($excerpt("# 標題\n- 清單") === "\\# 標題\n\\- 清單", '行首符號不變成格式');
    ok(count(explode("\n", $excerpt(implode("\n", range(1, 20))))) === 9, '摘要最多 8 行');
    $x = Notifier::embed($base, ['_subject' => 's', '_description' => '內文', '帳單金額' => 'NT$689 TWD', '帳單狀態' => '未付款', '原因' => "a\\_b ```\x1b[31m\n@everyone", '客戶編號' => '#7']);
    ok($x['description'] === "```ansi\n帳單金額  \x1b[1mNT\$689 TWD\x1b[0m\n帳單狀態  \x1b[1m\x1b[38;2;247;190;104m未付款\x1b[0m\n原因　　  \x1b[1m\x1b[38;2;255;133;148ma_b ''' [31m @everyone\x1b[0m\n```\n內文", '上色區塊 ' . json_encode($x['description']));
    ok(array_column($x['fields'], 'name') === ['客戶編號'], '重點欄位不重複列出');
    Notifier::set('show_color', '0'); Notifier::settings(true);
    $x = Notifier::embed($base, ['_subject' => 's', '帳單狀態' => '未付款']);
    ok(!isset($x['description']) && $x['fields'][0]['value'] === '未付款', '可以關閉文字顏色');
    Notifier::set('show_color', '1'); Notifier::settings(true);

    // 合併與上限
    Notifier::flush();
    ok(count($queue()) === 0, '全部送出');
    ok(max(array_map(fn ($s) => count($s[1]['embeds']), $sent)) <= 10, '每則最多 10 個');
    foreach ($sent as $s) ok($s[1]['allowed_mentions']['parse'] === [], '不觸發 @everyone');

    foreach ($sent as $s) { $links = array_filter(array_column($s[1]['embeds'], 'url')); ok(count($links) === count(array_unique($links)), '同一則訊息沒有重複連結'); }
    $sent = [];
    foreach (['InvoiceCreated', 'InvoicePaid'] as $h) $fire($h, ['invoiceid' => 2001]);
    $fire('TicketOpen', ['ticketid' => 4]);
    Notifier::flush();
    ok(array_map(fn ($s) => count($s[1]['embeds']), $sent) === [1, 2], '同一張帳單的通知分開送，其他照樣合併');

    // 重要通知標記身分組
    $sent = []; $fire('AfterModuleCreateFailed', ['params' => ['serviceid' => 1001], 'failureResponseMessage' => '庫存不足']); Notifier::flush();
    ok(($sent[0][1]['content'] ?? '') === '<@&123456789012345678>' && $sent[0][1]['allowed_mentions']['roles'] === ['123456789012345678'], '標記身分組');
    ok(str_contains(json_encode($sent[0][1], JSON_UNESCAPED_UNICODE), '庫存不足'), '失敗原因');
    $sent = []; $fire('InvoicePaid', ['invoiceid' => 2001]); Notifier::flush();
    ok(!isset($sent[0][1]['content']), '一般通知不標記');

    // 收款後帳單接著付清：只發付款通知，交易編號併入
    $texts = function () use ($queue) { return array_map(fn ($q) => json_encode(json_decode($q->payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $queue()); };
    $pay = ['userid' => 7, 'invoiceid' => 2001, 'amountin' => 549, 'gateway' => 'banktransfer', 'transid' => '12345-20261223'];
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('AddTransaction', $pay); $fire('InvoicePaid', ['invoiceid' => 2001]); $t = $texts();
    ok(count($t) === 1 && str_contains($t[0], '已完成付款') && str_contains($t[0], '12345-20261223') && !str_contains($t[0], '本次收款'), '付清只發一則');
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('AddTransaction', ['amountin' => 49, 'transid' => ''] + $pay); $fire('InvoicePaid', ['invoiceid' => 2001]); $t = $texts();
    ok(count($t) === 1 && str_contains($t[0], '本次收款') && !str_contains($t[0], '交易編號'), '最後一筆分次付款列出本次收款');
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('AddTransaction', $pay); ok(count($texts()) === 1, '部分付款仍通知');
    $fire('AddTransaction', ['invoiceid' => 2002] + $pay); $fire('InvoicePaid', ['invoiceid' => 2001]); ok(count($texts()) === 2, '不影響其他帳單');
    $db->exec('DELETE FROM mod_discordnotify_queue');
    $fire('AddTransaction', ['invoiceid' => 0] + $pay); $fire('AddTransaction', ['amountout' => 549, 'amountin' => 0] + $pay); $fire('InvoicePaid', ['invoiceid' => 2001]); ok(count($texts()) === 3, '無帳單收款與退款不合併');
    $db->exec('DELETE FROM mod_discordnotify_queue');

    // 失敗處理
    foreach ([[0, ''], [500, ''], [404, '']] as $reply) { $fire('InvoicePaid', ['invoiceid' => 2001]); Notifier::flush(); $q = $queue(); ok(count($q) === 1 && $q[0]->attempts == 1 && $q[0]->next_attempt > time(), "錯誤 {$reply[0]} 會保留重試"); $db->exec('DELETE FROM mod_discordnotify_queue'); }
    ok(!str_contains(Notifier::settings(true)['last_error'], 'webhooks/'), '錯誤不含網址');
    $reply = [429, '{"retry_after":5}']; $fire('InvoicePaid', ['invoiceid' => 2001]); Notifier::flush(); ok($queue()[0]->attempts == 0 && $queue()[0]->next_attempt >= time() + 4, '限速時等待');
    $n = count($sent); Notifier::flush(); ok(count($sent) === $n, '等待期間不重送');
    $db->exec('UPDATE mod_discordnotify_queue SET next_attempt = 0'); $reply = [204, '']; Notifier::flush(); ok(!$queue(), '恢復後補送');
    $fire('InvoicePaid', ['invoiceid' => 2001]); $fire('TicketOpen', ['ticketid' => 4]);
    $reply = fn ($u, $j) => str_contains($j, '無法登入') ? [400, ''] : [204, '']; Notifier::flush(); ok(!$queue(), '單一錯誤不影響其他');
    $reply = [204, '']; $lock = 0; $fire('InvoicePaid', ['invoiceid' => 2001]); Notifier::flush(); ok(count($queue()) === 1, '同時執行時不重複送'); $lock = 1; Notifier::flush();
    $db->exec('ALTER TABLE tblinvoices RENAME TO x'); $fire('InvoicePaid', ['invoiceid' => 2001]); ok(str_contains(Notifier::settings(true)['last_error'], 'InvoicePaid'), '資料庫錯誤不會中斷 WHMCS'); $db->exec('ALTER TABLE x RENAME TO tblinvoices');

    $links = array_column(discordnotify_samples(), 'url'); ok(count($links) === 5 && count(array_unique($links)) === 5, '範例連結都不同');

    // 分頻道、關閉項目、後台頁面
    $e2 = $all; unset($e2['InvoicePaid']);
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = ['do' => 'save', 'webhook' => ['tickets' => $b], 'event' => $e2, 'role' => '', 'show_color' => '1'];
    ob_start(); discordnotify_output(['modulelink' => 'addonmodules.php?module=discordnotify']); $html = ob_get_clean();
    ok($GLOBALS['tokens'] === 1, '檢查 token');
    ok(!str_contains($html, 'abc-DEF_1') && !str_contains($html, 'zzz'), '頁面不顯示 Webhook');
    ok(substr_count($html, 'name="event[') === count(Events::all()), '列出所有項目');
    $db->exec('DELETE FROM mod_discordnotify_queue'); $db->exec("UPDATE tbltickets SET status = 'Answered' WHERE id = 4");
    $fire('TicketAdminReply', ['ticketid' => 4, 'admin' => 'Alex', 'message' => 'x']); $fire('TicketStatusChange', ['ticketid' => 4, 'status' => 'Answered']); ok(count($queue()) === 1, '回覆時不重複通知狀態');
    $fire('TicketStatusChange', ['ticketid' => 4, 'status' => 'Closed']); ok(count($queue()) === 2, '不同狀態仍會通知');
    $fire('TicketStatusChange', ['ticketid' => 5, 'status' => 'Answered']); ok(count($queue()) === 3, '其他客服單仍會通知');
    $db->exec('DELETE FROM mod_discordnotify_queue'); $db->exec("UPDATE tbltickets SET status = 'Open' WHERE id = 4");
    $sent = []; $fire('InvoicePaid', ['invoiceid' => 2001]); $fire('TicketOpen', ['ticketid' => 4]); $fire('InvoiceUnpaid', ['invoiceid' => 2001]); Notifier::flush();
    ok(count($sent) === 2 && in_array($b, array_column($sent, 0)) && in_array($a, array_column($sent, 0)), '分頻道傳送且關閉的不送');
    $sent = []; $r = discordnotify_test(); ok(count($r) === 2 && $r[0][0] && count($sent) === 2, '測試通知');
    discordnotify_save(['clear' => ['tickets' => '1'], 'event' => $all]); ok(Notifier::webhook('tickets') === $a, '清除後改用共用頻道');
    if (($argv[1] ?? '') !== '') { file_put_contents($argv[1], $html); file_put_contents($argv[1] . '.json', json_encode($sent[0][1]['embeds'])); }
    echo 'PHP ' . PHP_VERSION . '，通知項目 ' . count(Events::all()) . "，通過 {$pass}，失敗 {$fail}\n";
    exit($fail ? 1 : 0);
}
