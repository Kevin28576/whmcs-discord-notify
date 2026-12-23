<?php

namespace DiscordNotify;

use WHMCS\Database\Capsule;

/**
 * 所有通知項目。內容只取編號、商品、金額與狀態，不使用客戶的姓名、電話、地址與密碼。
 * 客戶 Email 與客服單內文摘要可以在設定頁關閉。
 */
class Events
{
    const GROUPS = [
        'orders' => '訂單',
        'billing' => '帳務',
        'tickets' => '客服單',
        'services' => '主機與服務',
        'clients' => '客戶帳號',
        'system' => '系統與管理',
    ];

    const GREEN = 0x4BBDA6;
    const BLUE = 0x5B8DEF;
    const YELLOW = 0xE8A94A;
    const RED = 0xE5677A;
    const GRAY = 0x8792A6;
    const PURPLE = 0x8B7CF0;

    const CLIENT_FIELDS = [
        'firstname' => '名字', 'lastname' => '姓氏', 'companyname' => '公司名稱', 'email' => 'Email', 'address1' => '地址', 'address2' => '地址',
        'city' => '城市', 'state' => '縣市', 'postcode' => '郵遞區號', 'country' => '國家', 'phonenumber' => '電話', 'tax_id' => '統一編號',
        'status' => '狀態', 'groupid' => '客戶群組', 'currency' => '幣別', 'language' => '語言', 'notes' => '管理員備註',
    ];

    const STATUS = [
        'Pending' => '待處理', 'Active' => '啟用', 'Suspended' => '已暫停', 'Terminated' => '已終止', 'Cancelled' => '已取消', 'Fraud' => '詐騙',
        'Completed' => '已完成', 'Paid' => '已付款', 'Unpaid' => '未付款', 'Draft' => '草稿', 'Refunded' => '已退款', 'Collections' => '催收中',
        'Payment Pending' => '等待款項確認', 'Overdue' => '已逾期', 'Open' => '開啟', 'Answered' => '已回覆', 'Customer-Reply' => '客戶已回覆',
        'Closed' => '已關閉', 'On Hold' => '保留中', 'In Progress' => '處理中', 'High' => '高', 'Medium' => '中', 'Low' => '低',
        'Critical' => '緊急', 'Delivered' => '已送出', 'Accepted' => '已接受', 'Lost' => '未成交', 'Dead' => '已失效', 'Reported' => '已回報',
        'Investigating' => '調查中', 'Outage' => '中斷', 'Scheduled' => '已排程', 'Resolved' => '已解決',
    ];

    /** 通知類型與標題。{subject} 是主要對象，其他大括號取自同名欄位。 */
    const TEXT = [
        'AfterShoppingCartCheckout' => ['新訂單通知', '{subject} 已成立'],
        'OrderPaid' => ['訂單付款通知', '{subject} 已完成付款'],
        'AcceptOrder' => ['訂單接受通知', '{subject} 已接受'],
        'PendingOrder' => ['訂單狀態通知', '{subject} 已改回待處理'],
        'CancelOrder' => ['訂單取消通知', '{subject} 已取消'],
        'CancelAndRefundOrder' => ['訂單退款通知', '{subject} 已取消並退款'],
        'FraudOrder' => ['訂單風險通知', '{subject} 已標記為詐騙'],
        'FraudCheckFailed' => ['訂單風險通知', '{subject} 未通過詐騙檢查'],
        'DeleteOrder' => ['訂單刪除通知', '{subject} 已刪除'],
        'InvoiceCreated' => ['新帳單通知', '{subject} 已建立'],
        'InvoicePaid' => ['帳單付款通知', '{subject} 已完成付款'],
        'AddTransaction' => ['交易通知', '{subject} {金額}'],
        'LogTransaction' => ['付款閘道通知', '{subject} 已回傳付款結果'],
        'InvoiceUnpaid' => ['帳單狀態通知', '{subject} 已改為未付款'],
        'InvoiceCancelled' => ['帳單取消通知', '{subject} 已取消'],
        'InvoiceRefunded' => ['帳單退款通知', '{subject} 已退款'],
        'ManualRefund' => ['手動退款通知', '已手動退款 {退款金額}'],
        'InvoiceChangeGateway' => ['付款方式通知', '{subject} 已更換付款方式'],
        'InvoicePaymentReminder' => ['繳費提醒通知', '{subject} 已寄出繳費提醒'],
        'AddInvoiceLateFee' => ['帳單滯納金通知', '{subject} 已新增滯納金'],
        'QuoteCreated' => ['新報價單通知', '{subject} 已建立'],
        'QuoteStatusChange' => ['報價單狀態通知', '{subject} 狀態已變更'],
        'AcceptQuote' => ['報價單接受通知', '{subject} 客戶已接受'],
        'TicketOpen' => ['新客服單通知', '{subject} - {主旨}'],
        'TicketUserReply' => ['客戶回覆通知', '{subject} - {主旨}'],
        'TicketOpenAdmin' => ['新客服單通知', '{subject} - {主旨}'],
        'TicketAdminReply' => ['客服回覆通知', '{subject} - {主旨}'],
        'TicketAddNote' => ['客服單備註通知', '{subject} 已新增內部備註'],
        'TicketStatusChange' => ['客服單狀態通知', '{subject} 狀態已改為{狀態}'],
        'TicketClose' => ['客服單關閉通知', '{subject} 已關閉'],
        'TicketPriorityChange' => ['客服單優先順序通知', '{subject} 優先順序已改為{優先順序}'],
        'TicketDepartmentChange' => ['客服單轉換通知', '{subject} 已轉到{部門}'],
        'TicketFlagged' => ['客服單指派通知', '{subject} {指派}'],
        'TicketSubjectChange' => ['客服單主旨通知', '{subject} 主旨已變更'],
        'TicketMerge' => ['客服單合併通知', '其他客服單已併入{subject}'],
        'TicketSplit' => ['客服單拆分通知', '已拆分出{subject}'],
        'TicketDeleteReply' => ['客服單回覆刪除通知', '{subject} 有一則回覆已刪除'],
        'TicketDelete' => ['客服單刪除通知', '{subject} 已刪除'],
        'CancellationRequest' => ['取消服務申請', '{subject} 客戶申請取消'],
        'AfterProductUpgrade' => ['服務升級通知', '{subject} 已變更方案'],
        'AfterConfigOptionsUpgrade' => ['服務選項通知', '{subject} 已變更選項'],
        'ServiceEdit' => ['服務修改通知', '{subject} 資料已修改'],
        'ServiceRecurringCompleted' => ['服務續約通知', '{subject} 已達續約次數上限'],
        'ServiceDelete' => ['服務刪除通知', '{subject} 已刪除'],
        'AddonAdd' => ['附加服務通知', '{subject} 已新增'],
        'AddonActivation' => ['附加服務開通通知', '{subject} 已開通'],
        'AddonActivated' => ['附加服務通知', '{subject} 已改為啟用'],
        'AddonRenewal' => ['附加服務續約通知', '{subject} 已續約'],
        'AddonSuspended' => ['附加服務暫停通知', '{subject} 已暫停'],
        'AddonUnsuspended' => ['附加服務恢復通知', '{subject} 已恢復'],
        'AddonCancelled' => ['附加服務取消通知', '{subject} 已取消'],
        'AddonTerminated' => ['附加服務終止通知', '{subject} 已終止'],
        'AddonDeleted' => ['附加服務刪除通知', '{subject} 已刪除'],
        'ClientAdd' => ['新客戶通知', '{subject} 已完成註冊'],
        'ClientEdit' => ['客戶資料通知', '{subject} 資料已修改'],
        'ClientClose' => ['客戶帳號通知', '{subject} 帳號已關閉'],
        'PreDeleteClient' => ['客戶刪除通知', '{subject} 已刪除'],
        'AfterClientMerge' => ['客戶合併通知', '{併入} 已併入{subject}'],
        'ContactAdd' => ['聯絡人通知', '{subject} 已新增聯絡人'],
        'ContactEdit' => ['聯絡人通知', '{subject} 聯絡人資料已修改'],
        'ContactDelete' => ['聯絡人通知', '{subject} 已刪除聯絡人'],
        'UserLogin' => ['客戶登入通知', '{subject} 已登入'],
        'UserAdd' => ['新使用者通知', '{subject} 已建立'],
        'UserEdit' => ['使用者資料通知', '{subject} 資料已修改'],
        'UserChangePassword' => ['密碼變更通知', '{subject} 已變更登入密碼'],
        'UserEmailVerificationComplete' => ['Email 驗證通知', '{subject} 已完成驗證'],
        'DiscordLinkConnected' => ['Discord 連結通知', '{subject} 已連結 Discord'],
        'DiscordLinkDisconnected' => ['Discord 連結通知', '{subject} 已取消連結 Discord'],
        'AffiliateActivation' => ['推廣帳號通知', '{subject} 已啟用推廣帳號'],
        'AffiliateCommission' => ['推廣佣金通知', '{subject} 新增一筆佣金'],
        'AffiliateWithdrawalRequest' => ['佣金提領申請', '{subject} 申請提領佣金'],
        'AdminLogin' => ['管理員登入通知', '{subject} 已登入後台'],
        'AdminLogout' => ['管理員登出通知', '{subject} 已登出後台'],
        'AdminLoginFailed' => ['後台安全通知', '後台登入失敗'],
        'EmailFailed' => ['信件寄送通知', '信件寄送失敗'],
        'DailyCronJob' => ['自動化工作通知', '每日自動化工作已完成'],
        'ProductEdit' => ['商品修改通知', '{subject} 設定已修改'],
        'ProductDelete' => ['商品刪除通知', '{subject} 已刪除'],
        'ServerAdd' => ['伺服器通知', '{subject} 已新增'],
        'ServerEdit' => ['伺服器通知', '{subject} 設定已修改'],
        'ServerDelete' => ['伺服器通知', '{subject} 已刪除'],
        'AnnouncementAdd' => ['新公告通知', '{subject}'],
        'AnnouncementEdit' => ['公告修改通知', '{subject}'],
        'NetworkIssueAdd' => ['網路狀況通知', '{subject}'],
        'NetworkIssueEdit' => ['網路狀況更新', '{subject}'],
        'NetworkIssueClose' => ['網路狀況已解決', '{subject}'],
        'NetworkIssueReopen' => ['網路狀況重新開啟', '{subject}'],
        'NetworkIssueDelete' => ['網路狀況刪除', '{subject}'],
    ];

    const CYCLES = ['Free Account' => '免費', 'One Time' => '一次性', 'Monthly' => '月繳', 'Quarterly' => '季繳', 'Semi-Annually' => '半年繳', 'Annually' => '年繳', 'Biennially' => '兩年繳', 'Triennially' => '三年繳'];

    /** @var array<int, string> 這次操作中已發出回覆通知的客服單，以及通知裡顯示的狀態 */
    private static array $replied = [];

    /** @return array<string, array{group: string, label: string, hook: string, color: int, build: callable, urgent?: bool}> */
    public static function all(): array
    {
        static $events = null;
        if ($events !== null) {
            return $events;
        }
        $events = [];
        $add = function (string $group, int $color, string $hook, string $label, callable $build, bool $urgent = false, string $id = '') use (&$events): void {
            [$notice, $title] = self::TEXT[$id ?: $hook] ?? ["{$label}通知", '{subject} ' . preg_replace('/^服務/u', '', $label)];
            $events[$id ?: $hook] = compact('group', 'color', 'hook', 'label', 'notice', 'title', 'build', 'urgent');
        };

        // 訂單
        $add('orders', self::GREEN, 'AfterShoppingCartCheckout', '新訂單', fn ($v) => self::order($v['OrderID'] ?? 0));
        $order = fn ($v) => self::order($v['orderid'] ?? $v['orderId'] ?? 0);
        $add('orders', self::GREEN, 'OrderPaid', '訂單已付款', $order);
        $add('orders', self::GREEN, 'AcceptOrder', '訂單已接受', $order);
        $add('orders', self::GRAY, 'PendingOrder', '訂單改回待處理', $order);
        $add('orders', self::YELLOW, 'CancelOrder', '訂單取消', $order);
        $add('orders', self::YELLOW, 'CancelAndRefundOrder', '訂單取消並退款', $order);
        $add('orders', self::RED, 'FraudOrder', '訂單標記為詐騙', $order, true);
        $add('orders', self::RED, 'FraudCheckFailed', '訂單未通過詐騙檢查', $order, true);
        $add('orders', self::RED, 'DeleteOrder', '訂單刪除', $order);

        // 帳務
        $invoice = fn ($v) => self::invoice($v['invoiceid'] ?? 0);
        $add('billing', self::BLUE, 'InvoiceCreated', '新帳單', $invoice);
        $add('billing', self::GREEN, 'InvoicePaid', '帳單已付清', $invoice);
        $add('billing', self::GREEN, 'AddTransaction', '新增交易（收款或退款）', [self::class, 'transaction']);
        $add('billing', self::GRAY, 'LogTransaction', '付款閘道回傳結果', fn ($v) => ['_subject' => self::gateway($v['gateway'] ?? '') ?: '付款閘道', '結果' => self::clean($v['result'] ?? ''), '_link' => 'gatewaylog.php']);
        $add('billing', self::YELLOW, 'InvoiceUnpaid', '帳單改為未付款', $invoice);
        $add('billing', self::YELLOW, 'InvoiceCancelled', '帳單取消', $invoice);
        $add('billing', self::YELLOW, 'InvoiceRefunded', '帳單已退款', $invoice);
        $add('billing', self::YELLOW, 'ManualRefund', '手動退款', fn ($v) => ['退款金額' => self::amount($v['amount'] ?? '')]);
        $add('billing', self::GRAY, 'InvoiceChangeGateway', '帳單更換付款方式', $invoice);
        $add('billing', self::GRAY, 'InvoicePaymentReminder', '寄出繳費提醒', fn ($v) => self::invoice($v['invoiceid'] ?? 0) + ['提醒類型' => ['reminder' => '到期前提醒', 'firstoverdue' => '第一次逾期通知', 'secondoverdue' => '第二次逾期通知', 'thirdoverdue' => '第三次逾期通知'][$v['type'] ?? ''] ?? (string) ($v['type'] ?? '')]);
        $add('billing', self::YELLOW, 'AddInvoiceLateFee', '帳單加收滯納金', $invoice);
        $quote = fn ($v) => ['_subject' => '報價單 #' . (int) ($v['quoteid'] ?? 0), '狀態' => self::status($v['status'] ?? ''), '_link' => 'quotes.php?action=manage&id=' . (int) ($v['quoteid'] ?? 0)];
        $add('billing', self::BLUE, 'QuoteCreated', '新報價單', $quote);
        $add('billing', self::GRAY, 'QuoteStatusChange', '報價單狀態變更', $quote);
        $add('billing', self::GREEN, 'AcceptQuote', '客戶接受報價', $quote);

        // 客服單
        $ticket = fn ($v) => self::ticket($v['ticketid'] ?? $v['ticketId'] ?? 0);
        $message = fn ($v) => self::ticket($v['ticketid'] ?? 0) + ['_description' => self::excerpt($v['message'] ?? '')];
        $add('tickets', self::PURPLE, 'TicketOpen', '客戶開立新客服單', $message);
        $add('tickets', self::PURPLE, 'TicketUserReply', '客戶回覆客服單', $message);
        $add('tickets', self::GRAY, 'TicketOpenAdmin', '管理員開立客服單', $message);
        $add('tickets', self::GREEN, 'TicketAdminReply', '管理員回覆客服單', function ($v) use ($message) {
            $fields = $message($v) + ['回覆者' => self::clean($v['admin'] ?? '')];
            self::$replied[(int) ($v['ticketid'] ?? 0)] = $fields['狀態'] ?? '';

            return $fields;
        });
        $add('tickets', self::GRAY, 'TicketAddNote', '客服單新增內部備註', fn ($v) => self::ticket($v['ticketid'] ?? 0) + ['管理員' => self::admin($v['adminid'] ?? 0)]);
        $add('tickets', self::GRAY, 'TicketStatusChange', '客服單狀態變更', function ($v) {
            $status = self::status($v['status'] ?? '');

            // 回覆時會一併變更狀態，回覆通知已顯示相同狀態就不再發一則。
            return $status !== '' && (self::$replied[(int) ($v['ticketid'] ?? 0)] ?? null) === $status ? null : ['狀態' => $status] + self::ticket($v['ticketid'] ?? 0);
        });
        $add('tickets', self::GRAY, 'TicketClose', '客服單關閉', $ticket);
        $add('tickets', self::YELLOW, 'TicketPriorityChange', '客服單優先順序變更', fn ($v) => ['優先順序' => self::status($v['priority'] ?? '')] + self::ticket($v['ticketid'] ?? 0));
        $add('tickets', self::GRAY, 'TicketDepartmentChange', '客服單轉換部門', fn ($v) => ['部門' => self::department($v['deptid'] ?? 0)] + self::ticket($v['ticketid'] ?? 0));
        $add('tickets', self::GRAY, 'TicketFlagged', '客服單指派', fn ($v) => self::ticket($v['ticketid'] ?? 0) + ['指派' => empty($v['adminid']) && empty($v['adminname']) ? '已取消指派' : '已指派給 ' . (self::clean($v['adminname'] ?? '') ?: self::admin($v['adminid'] ?? 0))]);
        $add('tickets', self::GRAY, 'TicketSubjectChange', '客服單主旨變更', fn ($v) => ['主旨' => self::clean($v['subject'] ?? '')] + self::ticket($v['ticketid'] ?? 0));
        $add('tickets', self::GRAY, 'TicketMerge', '客服單合併', fn ($v) => self::ticket($v['masterTicketId'] ?? 0));
        $add('tickets', self::GRAY, 'TicketSplit', '客服單拆分', fn ($v) => self::ticket($v['newTicketID'] ?? 0));
        $add('tickets', self::RED, 'TicketDeleteReply', '客服單回覆刪除', fn ($v) => self::ticket($v['ticketId'] ?? 0) + ['管理員' => self::admin($v['adminId'] ?? 0)]);
        $add('tickets', self::RED, 'TicketDelete', '客服單刪除', fn ($v) => ['管理員' => self::admin($v['adminId'] ?? 0), '_link' => ''] + self::ticket($v['ticketId'] ?? 0));

        // 主機與服務
        foreach (['Create' => ['開通', self::GREEN], 'Suspend' => ['暫停', self::YELLOW], 'Unsuspend' => ['恢復', self::GREEN], 'Terminate' => ['終止', self::RED], 'ChangePackage' => ['變更方案', self::BLUE], 'ChangePassword' => ['變更密碼', self::GRAY], 'Custom' => ['自訂操作', self::GRAY]] as $action => [$name, $color]) {
            $add('services', $color, "AfterModule{$action}", "服務{$name}成功", fn ($v) => self::service($v['params']['serviceid'] ?? $v['serviceid'] ?? 0));
            $add('services', self::RED, "AfterModule{$action}Failed", "服務{$name}失敗", fn ($v) => self::service($v['params']['serviceid'] ?? 0) + ['原因' => self::clean($v['failureResponseMessage'] ?? '')], true);
        }
        $service = fn ($v) => self::service($v['serviceid'] ?? 0);
        $add('services', self::YELLOW, 'CancellationRequest', '客戶申請取消服務', fn ($v) => self::service($v['relid'] ?? 0) + ['取消時間' => ['Immediate' => '立即', 'End of Billing Period' => '帳期結束時'][$v['type'] ?? ''] ?? (string) ($v['type'] ?? ''), '_description' => self::excerpt($v['reason'] ?? '')], true);
        $upgrade = fn ($v) => self::upgrade($v['upgradeid'] ?? 0);
        $add('services', self::BLUE, 'AfterProductUpgrade', '服務升級或降級', $upgrade);
        $add('services', self::BLUE, 'AfterConfigOptionsUpgrade', '服務選項變更', $upgrade);
        $add('services', self::GRAY, 'ServiceEdit', '服務資料修改', $service);
        $add('services', self::GRAY, 'ServiceRecurringCompleted', '服務達到續約次數上限', $service);
        $add('services', self::RED, 'ServiceDelete', '服務刪除', fn ($v) => ['_subject' => '服務 #' . (int) ($v['serviceid'] ?? 0)] + self::person($v['userid'] ?? 0));
        $addon = fn ($v) => self::addon($v);
        foreach (['AddonAdd' => ['新增', self::BLUE], 'AddonActivation' => ['開通', self::GREEN], 'AddonActivated' => ['改為啟用', self::GREEN], 'AddonRenewal' => ['續約', self::GREEN], 'AddonSuspended' => ['暫停', self::YELLOW], 'AddonUnsuspended' => ['恢復', self::GREEN], 'AddonCancelled' => ['取消', self::YELLOW], 'AddonTerminated' => ['終止', self::RED]] as $hook => [$name, $color]) {
            $add('services', $color, $hook, "附加服務{$name}", $addon);
        }
        $add('services', self::RED, 'AddonDeleted', '附加服務刪除', fn ($v) => ['_subject' => '附加服務 #' . (int) ($v['id'] ?? 0)]);

        // 客戶帳號
        $client = fn ($v) => ['_subject' => '客戶 ' . self::client($v['userid'] ?? $v['client_id'] ?? 0)] + self::person($v['userid'] ?? $v['client_id'] ?? 0) + ['_link' => 'clientssummary.php?userid=' . (int) ($v['userid'] ?? $v['client_id'] ?? 0)];
        $add('clients', self::GREEN, 'ClientAdd', '新客戶註冊', $client);
        $add('clients', self::GRAY, 'ClientEdit', '客戶資料修改', fn ($v) => self::changes($v, $client($v)));
        $add('clients', self::YELLOW, 'ClientClose', '客戶帳號關閉', $client);
        $add('clients', self::RED, 'PreDeleteClient', '客戶刪除', fn ($v) => ['_subject' => '客戶 ' . self::client($v['userid'] ?? 0)] + self::person($v['userid'] ?? 0));
        $add('clients', self::YELLOW, 'AfterClientMerge', '客戶合併', fn ($v) => ['_subject' => '客戶 ' . self::client($v['toUserID'] ?? 0), '併入' => '客戶 ' . self::client($v['fromUserID'] ?? 0)] + self::person($v['toUserID'] ?? 0) + ['_link' => 'clientssummary.php?userid=' . (int) ($v['toUserID'] ?? 0)]);
        $add('clients', self::GRAY, 'ContactAdd', '新增聯絡人', $client);
        $add('clients', self::GRAY, 'ContactEdit', '聯絡人資料修改', fn ($v) => self::changes($v, $client($v)));
        $add('clients', self::GRAY, 'ContactDelete', '刪除聯絡人', $client);
        $user = fn ($v) => self::user($v['user_id'] ?? $v['userid'] ?? $v['userId'] ?? 0);
        // 重複送出表單、更換裝置模式都會再觸發一次登入，同一人從同一個 IP 登入，24 小時內只通知一次
        $add('clients', self::GRAY, 'UserLogin', '客戶登入', fn ($v) => Notifier::repeated('login|' . ($v['user']->id ?? 0) . '|' . self::ip(), 86400) ? null : self::user($v['user']->id ?? 0) + ['IP' => self::ip()]);
        $add('clients', self::GRAY, 'UserAdd', '新增登入使用者', $user);
        $add('clients', self::GRAY, 'UserEdit', '登入使用者資料修改', fn ($v) => self::changes($v, $user($v)));
        $add('clients', self::YELLOW, 'UserChangePassword', '登入密碼變更', $user);
        $add('clients', self::GREEN, 'UserEmailVerificationComplete', '完成 Email 驗證', $user);
        $add('clients', self::GREEN, 'DiscordLinkConnected', '連結 Discord 帳號', $client);
        $add('clients', self::GRAY, 'DiscordLinkDisconnected', '取消連結 Discord 帳號', fn ($v) => $client($v) + ['Discord' => self::mention($v['discordid'] ?? '')]);
        $add('clients', self::BLUE, 'AffiliateActivation', '啟用推廣帳號', $client);
        $add('clients', self::GRAY, 'AffiliateCommission', '推廣佣金', fn ($v) => ['_subject' => '推廣帳號 #' . (int) ($v['affiliateId'] ?? 0), '佣金' => self::amount($v['commissionAmount'] ?? '')]);
        $add('clients', self::YELLOW, 'AffiliateWithdrawalRequest', '申請提領佣金', fn ($v) => ['_subject' => '客戶 ' . self::client($v['clientId'] ?? 0)] + self::person($v['clientId'] ?? 0) + ['金額' => self::amount($v['balance'] ?? '')]);

        // 系統與管理
        $add('system', self::BLUE, 'AdminLogin', '管理員登入', fn ($v) => ['_subject' => self::admin($v['adminid'] ?? 0), 'IP' => self::ip()]);
        $add('system', self::GRAY, 'AdminLogout', '管理員登出', fn ($v) => ['_subject' => self::admin($v['adminid'] ?? 0)]);
        $add('system', self::RED, 'LogActivity', '管理員登入失敗', fn ($v) => stripos($v['description'] ?? '', 'Failed Admin Login') === false ? null : ['IP' => self::ip()], true, 'AdminLoginFailed');
        $add('system', self::RED, 'LogActivity', '信件寄送失敗', fn ($v) => preg_match('/email.*(fail|error|could not)|(fail|error).*email/i', $v['description'] ?? '') ? ['_description' => self::clean($v['description']), '_link' => 'systemactivitylog.php'] : null, true, 'EmailFailed');
        $add('system', self::GREEN, 'DailyCronJob', '每日自動化工作完成', fn ($v) => ['完成時間' => date('Y-m-d H:i'), '_link' => 'automationstatus.php']);
        $product = fn ($v) => ['_subject' => self::product($v['pid'] ?? 0), '_link' => 'configproducts.php?action=edit&id=' . (int) ($v['pid'] ?? 0)];
        $add('system', self::GRAY, 'ProductEdit', '商品設定修改', $product);
        $add('system', self::RED, 'ProductDelete', '商品刪除', fn ($v) => ['_subject' => self::product($v['pid'] ?? 0)]);
        $server = fn ($v) => ['_subject' => self::clean(self::value('SELECT name FROM tblservers WHERE id = ?', $v['serverid'] ?? 0)) ?: '#' . (int) ($v['serverid'] ?? 0), '_link' => 'configservers.php'];
        $add('system', self::BLUE, 'ServerAdd', '新增伺服器', $server);
        $add('system', self::GRAY, 'ServerEdit', '伺服器設定修改', $server);
        $add('system', self::RED, 'ServerDelete', '伺服器刪除', $server);
        $news = fn ($v) => ['_subject' => self::clean($v['title'] ?? '') ?: '公告', '狀態' => empty($v['published']) ? '未發布' : '已發布', '_link' => 'supportannouncements.php'];
        $add('system', self::BLUE, 'AnnouncementAdd', '新增公告', $news);
        $add('system', self::GRAY, 'AnnouncementEdit', '公告修改', $news);
        $issue = fn ($v) => ['_subject' => self::clean($v['title'] ?? self::value('SELECT title FROM tblnetworkissues WHERE id = ?', $v['id'] ?? 0)) ?: '網路狀況', '狀態' => self::status($v['status'] ?? ''), '優先順序' => self::status($v['priority'] ?? ''), '_link' => 'networkissues.php'];
        $add('system', self::RED, 'NetworkIssueAdd', '新增網路狀況', $issue);
        $add('system', self::GRAY, 'NetworkIssueEdit', '網路狀況修改', $issue);
        $add('system', self::GREEN, 'NetworkIssueClose', '網路狀況已解決', $issue);
        $add('system', self::RED, 'NetworkIssueReopen', '網路狀況重新開啟', $issue);
        $add('system', self::GRAY, 'NetworkIssueDelete', '網路狀況刪除', $issue);

        return $events;
    }

    private static function row(string $sql, $id): ?object
    {
        $id = (int) $id;

        return $id > 0 ? (Capsule::connection()->select($sql, [$id])[0] ?? null) : null;
    }

    private static function value(string $sql, $id): string
    {
        $row = self::row($sql, $id);

        return $row ? (string) current((array) $row) : '';
    }

    /** 移除 Email 與類似金鑰的長字串，並避免文字被 Discord 當成格式。 */
    public static function clean($text, bool $lines = false): string
    {
        $text = html_entity_decode(html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
        // 保留換行時整段一起遮蔽，密碼寫在下一行也擋得到。
        $text = trim(($lines ? preg_replace(['/\s*\R\s*/u', '/[^\S\n]+/u'], ["\n", ' '], $text) : preg_replace('/\s+/u', ' ', $text)) ?? '');
        $text = preg_replace('/[^\s@<>"\'(]+@[^\s@<>"\')]+/u', '（Email 已隱藏）', $text);
        $text = preg_replace('/(\bpassword|\bpasswd|\bpwd|\btoken|\bsecret|\bapi[_ -]?key|密碼|金鑰|權杖)(["\']?\s*(?:[:=：]|是|為)\s*)\S+/iu', '$1$2（已隱藏）', $text);
        $text = preg_replace('/[A-Za-z0-9_\-+\/=]{32,}/', '（已隱藏）', $text);

        return self::escape(mb_strlen($text) > 400 ? mb_substr($text, 0, 400) . '…' : $text);
    }

    private static function escape(string $text): string
    {
        return preg_replace('/([\\\\*_~`|>\[\]])/', '\\\\$1', $text);
    }

    /** 客服單內文摘要。 */
    private static function excerpt($text): string
    {
        if (!Notifier::option('show_message')) {
            return '';
        }
        $text = self::clean($text, true);
        if (mb_strlen($text) > 160) {
            $text = rtrim(mb_substr($text, 0, 160), '\\') . '…';
        }
        $rows = explode("\n", $text);
        if (count($rows) > 8) {
            $rows = array_merge(array_slice($rows, 0, 8), ['…']);
        }

        // 行首的 # 與 - 會被 Discord 當成標題或清單。
        return preg_replace('/^(?=[#-])/m', '\\\\', implode("\n", $rows));
    }

    private static function person($id): array
    {
        $fields = ['客戶編號' => self::client($id)];
        if (Notifier::option('show_email')) {
            $fields['客戶 Email'] = self::spoiler(self::value('SELECT email FROM tblclients WHERE id = ?', $id));
        }
        $discord = self::discord($id);

        return $discord === '' ? $fields : $fields + ['Discord' => $discord];
    }

    /** 「Discord 帳號連結」模組的連結紀錄，沒有安裝時略過。 */
    private static function discord($id): string
    {
        try {
            $account = self::row('SELECT discord_id, username FROM mod_discordlink_accounts WHERE client_id = ?', $id);
        } catch (\Throwable) {
            return '';
        }

        return $account ? trim(self::mention($account->discord_id) . ' ' . self::escape((string) $account->username)) : '';
    }

    /** 卡片內的提及只會顯示名稱並可點開個人檔案，不會通知對方。 */
    private static function mention($id): string
    {
        return preg_match('/^\d{15,22}$/D', (string) $id) ? "<@{$id}>" : '';
    }

    private static function user($id): array
    {
        $fields = ['_subject' => '使用者 #' . (int) $id];
        if (Notifier::option('show_email')) {
            $fields['Email'] = self::spoiler(self::value('SELECT email FROM tblusers WHERE id = ?', $id));
        }

        return $fields;
    }

    private static function date($date): string
    {
        return preg_match('/^[1-9]\d{3}-\d\d-\d\d/', (string) $date, $match) ? $match[0] : '';
    }

    private static function status($status): string
    {
        return self::STATUS[(string) $status] ?? self::clean($status);
    }

    private static function client($id): string
    {
        return (int) $id > 0 ? '#' . (int) $id : '訪客';
    }

    private static function admin($id): string
    {
        return self::clean(self::value('SELECT username FROM tbladmins WHERE id = ?', $id)) ?: '系統';
    }

    private static function product($id): string
    {
        return self::clean(self::value('SELECT name FROM tblproducts WHERE id = ?', $id)) ?: '#' . (int) $id;
    }

    private static function department($id): string
    {
        return self::clean(self::value('SELECT name FROM tblticketdepartments WHERE id = ?', $id));
    }

    private static function gateway($module): string
    {
        $row = Capsule::connection()->select("SELECT value FROM tblpaymentgateways WHERE gateway = ? AND setting = 'name'", [(string) $module])[0] ?? null;

        return self::clean($row->value ?? $module);
    }

    private static function ip(): string
    {
        return (string) (filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '');
    }

    /** 整數金額不顯示小數，例如 689.00 顯示為 689。 */
    private static function amount($amount): string
    {
        return is_numeric($amount) ? preg_replace('/\.00$/', '', number_format((float) $amount, 2)) : preg_replace('/\.00(?!\d)/', '', self::clean($amount));
    }

    /** 以 Discord 隱藏文字顯示，點擊後才看得到。 */
    private static function spoiler($text): string
    {
        return (string) $text === '' ? '' : '||' . self::escape((string) $text) . '||';
    }

    private static function money($amount, $clientId, $currencyId = 0): string
    {
        $currency = self::row('SELECT c.prefix, c.suffix FROM tblcurrencies c JOIN tblclients u ON u.currency = c.id WHERE u.id = ?', $clientId)
            ?? self::row('SELECT prefix, suffix FROM tblcurrencies WHERE id = ?', $currencyId);

        return self::clean(($currency->prefix ?? '') . self::amount($amount) . ' ' . ($currency->suffix ?? ''));
    }

    private static function order($id): array
    {
        $order = self::row('SELECT o.id, o.ordernum, o.userid, o.amount, o.paymentmethod, o.invoiceid, i.status FROM tblorders o LEFT JOIN tblinvoices i ON i.id = o.invoiceid WHERE o.id = ?', $id);
        if (!$order) {
            return ['_subject' => '訂單 #' . (int) $id];
        }
        $names = [];
        foreach (Capsule::connection()->select('SELECT p.name FROM tblhosting h JOIN tblproducts p ON p.id = h.packageid WHERE h.orderid = ? UNION ALL SELECT a.name FROM tblhostingaddons h JOIN tbladdons a ON a.id = h.addonid WHERE h.orderid = ?', [$order->id, $order->id]) as $item) {
            $names[] = self::clean($item->name);
        }

        return ['_subject' => "訂單 #{$order->id}"] + self::person($order->userid) + [
            '訂單金額' => self::money($order->amount, $order->userid),
            '商品' => implode('、', $names),
            '付款方式' => self::gateway($order->paymentmethod),
            '付款狀態' => self::status($order->status),
            '帳單編號' => $order->invoiceid ? "#{$order->invoiceid}" : '',
            '訂單號碼' => self::clean($order->ordernum),
            '_link' => "orders.php?action=view&id={$order->id}",
        ];
    }

    private static function invoice($id): array
    {
        $invoice = self::row('SELECT id, userid, total, status, paymentmethod, duedate FROM tblinvoices WHERE id = ?', $id);
        if (!$invoice) {
            return ['_subject' => '帳單 #' . (int) $id];
        }
        $items = array_map(fn ($item) => mb_substr(self::clean(strtok((string) $item->description, "\n")), 0, 80), Capsule::connection()->select('SELECT description FROM tblinvoiceitems WHERE invoiceid = ? ORDER BY id LIMIT 4', [$invoice->id]));

        return ['_subject' => "帳單 #{$invoice->id}"] + self::person($invoice->userid) + [
            '帳單金額' => self::money($invoice->total, $invoice->userid),
            '付款方式' => self::gateway($invoice->paymentmethod),
            '帳單狀態' => self::status($invoice->status),
            '到期日' => self::date($invoice->duedate),
            '_wide' => ['帳單項目' => implode("\n", array_slice($items, 0, 3)) . (count($items) > 3 ? "\n…" : '')],
            '_link' => "invoices.php?action=edit&id={$invoice->id}",
        ];
    }

    public static function transaction(array $v): array
    {
        $client = (int) ($v['userid'] ?? 0);
        // 官方文件的參數名稱是 invocieid，兩種寫法都接受。
        $invoice = (int) ($v['invoiceid'] ?? $v['invocieid'] ?? 0);
        $out = (float) ($v['amountout'] ?? 0);

        return [
            '_subject' => $out > 0 ? '退款或支出' : '已收款',
            '金額' => self::money($out > 0 ? $out : ($v['amountin'] ?? 0), $client, $v['currency'] ?? 0),
            '付款方式' => self::gateway($v['gateway'] ?? ''),
        ] + ($client ? self::person($client) : []) + [
            '帳單編號' => $invoice ? "#{$invoice}" : '',
            '交易編號' => mb_substr(self::escape(preg_replace('/[^\w.\-]/', '', (string) ($v['transid'] ?? ''))), 0, 60),
            '_link' => $invoice ? "invoices.php?action=edit&id={$invoice}" : 'transactions.php',
        ];
    }

    private static function ticket($id): array
    {
        $ticket = self::row('SELECT id, tid, did, userid, title, status, urgency FROM tbltickets WHERE id = ?', $id);
        if (!$ticket) {
            return ['_subject' => '客服單（內部編號 ' . (int) $id . '）'];
        }

        return [
            '_subject' => '客服單 #' . self::clean($ticket->tid),
            '主旨' => self::clean($ticket->title),
            '優先順序' => self::status($ticket->urgency),
            '部門' => self::department($ticket->did),
            '狀態' => self::status($ticket->status),
        ] + self::person($ticket->userid) + ['_link' => "supporttickets.php?action=view&id={$ticket->id}"];
    }

    private static function service($id): array
    {
        $service = self::row('SELECT h.id, h.userid, h.domainstatus, h.nextduedate, h.billingcycle, h.amount, p.name, s.name AS server FROM tblhosting h LEFT JOIN tblproducts p ON p.id = h.packageid LEFT JOIN tblservers s ON s.id = h.server WHERE h.id = ?', $id);
        if (!$service) {
            return ['_subject' => '服務 #' . (int) $id];
        }

        return ['_subject' => "服務 #{$service->id}", '商品' => self::clean($service->name)] + self::person($service->userid) + [
            '服務狀態' => self::status($service->domainstatus),
            '伺服器' => self::clean($service->server),
            '續約金額' => self::money($service->amount, $service->userid) . '（' . (self::CYCLES[$service->billingcycle] ?? self::clean($service->billingcycle)) . '）',
            '下次到期日' => self::date($service->nextduedate),
            '_link' => "clientsservices.php?userid={$service->userid}&id={$service->id}",
        ];
    }

    private static function addon(array $v): array
    {
        $name = self::clean(self::value('SELECT name FROM tbladdons WHERE id = ?', $v['addonid'] ?? 0));
        $client = (int) ($v['userid'] ?? $v['clientid'] ?? 0);

        return ['_subject' => '附加服務「' . ($name ?: '#' . (int) ($v['id'] ?? 0)) . '」', '所屬服務' => '#' . (int) ($v['serviceid'] ?? 0)] + self::person($client) + [
            '_link' => "clientsservices.php?userid={$client}&id=" . (int) ($v['serviceid'] ?? 0),
        ];
    }

    private static function upgrade($id): array
    {
        $upgrade = self::row('SELECT relid, type FROM tblupgrades WHERE id = ?', $id);

        return $upgrade ? self::service($upgrade->relid) : ['_subject' => '升級 #' . (int) $id];
    }

    /** 只列出改了哪些欄位，不列出內容。沒有任何變動時不通知。 */
    private static function changes(array $new, array $fields): ?array
    {
        if (!is_array($new['olddata'] ?? null)) {
            return $fields;
        }
        $changed = [];
        foreach (self::CLIENT_FIELDS as $key => $label) {
            if (array_key_exists($key, $new) && array_key_exists($key, $new['olddata']) && (string) $new[$key] !== (string) $new['olddata'][$key]) {
                $changed[$label] = true;
            }
        }

        return $changed ? $fields + ['修改欄位' => implode('、', array_keys($changed))] : null;
    }
}
