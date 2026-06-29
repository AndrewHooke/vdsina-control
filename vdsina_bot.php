<?php
error_reporting(0);
set_time_limit(0);

$vk_token = "";
$confirmation_token = "";
$allowed_users = [];

$vdsina_accounts = [
    ["name" => "RU", "url" => "https://userapi.vdsina.ru/v1", "token" => "", "currency" => "руб."],
    ["name" => "COM", "url" => "https://userapi.vdsina.com/v1", "token" => "", "currency" => "$"]
];

function api($url, $token, $ep, $params = []) {
    $ch = curl_init();
    $query = $params ? '?' . http_build_query($params) : '';
    curl_setopt($ch, CURLOPT_URL, $url . $ep . $query);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer " . $token]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);
    if (!$response) return null;
    return json_decode($response, true);
}

function vk_send($user_id, $message, $keyboard = null) {
    global $vk_token;
    $params = [
        "user_id" => $user_id,
        "message" => $message,
        "random_id" => rand(1, 999999999),
        "v" => "5.131"
    ];
    if ($keyboard) $params["keyboard"] = json_encode($keyboard);
    file_get_contents("https://api.vk.com/method/messages.send?" . http_build_query($params) . "&access_token=" . $vk_token);
}

function vk_event_answer($event_id, $user_id, $peer_id, $payload = []) {
    global $vk_token;
    $params = [
        "event_id" => $event_id,
        "user_id" => $user_id,
        "peer_id" => $peer_id,
        "event_data" => json_encode($payload),
        "v" => "5.131",
        "access_token" => $vk_token
    ];
    file_get_contents("https://api.vk.com/method/messages.sendMessageEventAnswer?" . http_build_query($params));
}

function main_keyboard() {
    return [
        "one_time" => false,
        "buttons" => [
            [
                ["action" => ["type" => "text", "label" => "📊 Сервера"], "color" => "primary"],
                ["action" => ["type" => "text", "label" => "💰 Баланс"], "color" => "secondary"]
            ],
            [
                ["action" => ["type" => "text", "label" => "🌐 IP адреса"], "color" => "default"],
                ["action" => ["type" => "text", "label" => "📁 DNS домены"], "color" => "default"]
            ],
            [
                ["action" => ["type" => "text", "label" => "ℹ️ О сервере"], "color" => "primary"],
                ["action" => ["type" => "text", "label" => "📈 Статистика"], "color" => "secondary"],
                ["action" => ["type" => "text", "label" => "📝 DNS"], "color" => "default"]
            ],
            [
                ["action" => ["type" => "text", "label" => "🔄 Обновить"], "color" => "default"],
                ["action" => ["type" => "text", "label" => "👀 Помощь"], "color" => "default"]
            ]
        ]
    ];
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

function get_all_servers() {
    global $vdsina_accounts;
    $result = [];
    foreach ($vdsina_accounts as $acc) {
        $data = api($acc["url"], $acc["token"], "/server");
        if ($data && $data['status'] === 'ok' && !empty($data['data'])) {
            foreach ($data['data'] as $srv) {
                $result[] = [
                    'id' => $srv['id'],
                    'name' => $srv['name'],
                    'account' => $acc['name']
                ];
            }
        }
    }
    return $result;
}

function get_all_dns() {
    global $vdsina_accounts;
    $result = [];
    foreach ($vdsina_accounts as $acc) {
        $data = api($acc["url"], $acc["token"], "/dns");
        if ($data && $data['status'] === 'ok' && !empty($data['data'])) {
            foreach ($data['data'] as $zone) {
                $result[] = [
                    'id' => $zone['id'],
                    'name' => $zone['name'],
                    'account' => $acc['name']
                ];
            }
        }
    }
    return $result;
}

function inline_servers_keyboard() {
    $servers = get_all_servers();
    $buttons = [];
    foreach ($servers as $s) {
        $buttons[] = [[
            "action" => [
                "type" => "callback",
                "label" => "{$s['account']} - {$s['name']}",
                "payload" => json_encode(["a" => "server", "id" => $s['id']])
            ]
        ]];
    }
    if (empty($buttons)) $buttons = [[["action" => ["type" => "callback", "label" => "Нет серверов", "payload" => json_encode(["a" => "none"])]]]];
    return ["inline" => true, "buttons" => $buttons];
}

function inline_stats_select_keyboard() {
    $servers = get_all_servers();
    $buttons = [];
    foreach ($servers as $s) {
        $buttons[] = [[
            "action" => [
                "type" => "callback",
                "label" => "{$s['account']} - {$s['name']}",
                "payload" => json_encode(["a" => "stats_select", "id" => $s['id']])
            ]
        ]];
    }
    if (empty($buttons)) $buttons = [[["action" => ["type" => "callback", "label" => "Нет серверов", "payload" => json_encode(["a" => "none"])]]]];
    return ["inline" => true, "buttons" => $buttons];
}

function inline_stats_date_keyboard($server_id) {
    $buttons = [];
    for ($i = 0; $i <= 5; $i++) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $label = date('d.m.Y', strtotime("-$i days"));
        $buttons[] = [[
            "action" => [
                "type" => "callback",
                "label" => $label,
                "payload" => json_encode(["a" => "stats_date", "id" => $server_id, "date" => $date])
            ]
        ]];
    }
    return ["inline" => true, "buttons" => $buttons];
}

function inline_dns_keyboard() {
    $zones = get_all_dns();
    $buttons = [];
    foreach ($zones as $z) {
        $buttons[] = [[
            "action" => [
                "type" => "callback",
                "label" => "{$z['account']} - {$z['name']}",
                "payload" => json_encode(["a" => "dns", "id" => $z['id']])
            ]
        ]];
    }
    if (empty($buttons)) $buttons = [[["action" => ["type" => "callback", "label" => "Нет DNS-зон", "payload" => json_encode(["a" => "none"])]]]];
    return ["inline" => true, "buttons" => $buttons];
}

function get_server_info($server_id) {
    global $vdsina_accounts;
    foreach ($vdsina_accounts as $acc) {
        $info = api($acc["url"], $acc["token"], "/server/{$server_id}");
        if ($info && $info['status'] === 'ok') {
            $s = $info['data'];
            $msg = "🖥️ Сервер ID: {$s['id']}\n";
            $msg .= "Имя: {$s['name']}\n";
            $msg .= "Статус: {$s['status']}\n";
            $msg .= "IP: {$s['ip']['ip']}\n";
            $msg .= "Создан: {$s['created']}\n";
            $msg .= "Окончание: {$s['end']}\n";
            $msg .= "Автопродление: " . ($s['autoprolong'] ? 'Да' : 'Нет') . "\n";
            $msg .= "План: {$s['server-plan']['name']}\n";
            $msg .= "Группа: {$s['server-group']['name']}\n";
            $msg .= "Шаблон: {$s['template']['name']}\n";
            $msg .= "Дата-центр: {$s['datacenter']['name']} ({$s['datacenter']['country']})\n";
            $msg .= "Конфигурация:\n";
            $msg .= "  CPU: {$s['data']['cpu']['value']} {$s['data']['cpu']['for']}\n";
            $msg .= "  RAM: {$s['data']['ram']['value']} {$s['data']['ram']['for']} (" . formatBytes($s['data']['ram']['bytes']) . ")\n";
            $msg .= "  Диск: {$s['data']['disk']['value']} {$s['data']['disk']['for']} (" . formatBytes($s['data']['disk']['bytes']) . ")\n";
            $msg .= "  Трафик: {$s['data']['traff']['value']} {$s['data']['traff']['for']} (" . formatBytes($s['data']['traff']['bytes']) . ")\n";
            $msg .= "Использовано трафика в этом месяце: " . formatBytes($s['bandwidth']['current_month']) . "\n";
            $msg .= "В прошлом месяце: " . formatBytes($s['bandwidth']['past_month']) . "\n";
            return $msg;
        }
    }
    return "❌ Сервер с ID $server_id не найден.";
}

function get_server_stat_by_date($server_id, $date) {
    global $vdsina_accounts;
    $from = $date;
    $to = $date;
    foreach ($vdsina_accounts as $acc) {
        $stat = api($acc["url"], $acc["token"], "/server.stat/{$server_id}", ['from' => $from, 'to' => $to]);
        if ($stat && $stat['status'] === 'ok' && !empty($stat['data'])) {
            $total_cpu = 0;
            $total_rx = 0;
            $total_tx = 0;
            $count = count($stat['data']);
            $hourly = "";
            foreach ($stat['data'] as $row) {
                $cpu = round($row['stat']['cpu'], 1);
                $rx = $row['stat']['vnet_rx'] ?? 0;
                $tx = $row['stat']['vnet_tx'] ?? 0;
                $total_cpu += $cpu;
                $total_rx += $rx;
                $total_tx += $tx;
                $hourly .= "{$row['dt']} | CPU {$cpu}% | ↓ " . formatBytes($rx) . " ↑ " . formatBytes($tx) . "\n";
            }
            $avg_cpu = round($total_cpu / $count, 1);
            $msg = "📊 Статистика сервера ID $server_id за $date:\n";
            $msg .= "Средний CPU: {$avg_cpu}%\n";
            $msg .= "Общий трафик за день: ↓ " . formatBytes($total_rx) . " ↑ " . formatBytes($total_tx) . "\n";
            $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
            $msg .= $hourly;
            return $msg;
        }
    }
    return "❌ Не удалось получить статистику для сервера $server_id за $date.";
}

function get_dns_records($zone_id) {
    global $vdsina_accounts;
    foreach ($vdsina_accounts as $acc) {
        $records = api($acc["url"], $acc["token"], "/dns.record/{$zone_id}");
        if ($records && $records['status'] === 'ok') {
            $msg = "📁 DNS записи для зоны ID $zone_id:\n";
            foreach ($records['data'] as $rec) {
                $msg .= "{$rec['host']}  {$rec['type']}";
                if ($rec['priority']) $msg .= "  prio:{$rec['priority']}";
                $msg .= "  → {$rec['value']}\n";
                if (strlen($msg) > 4000) break;
            }
            return $msg;
        }
    }
    return "❌ DNS-зона с ID $zone_id не найдена.";
}

// Обработка действий
$input = json_decode(file_get_contents("php://input"), true);
if (!$input) exit("ok");

if ($input["type"] == "confirmation") exit($confirmation_token);

if ($input["type"] == "message_event") {
    $event_id = $input["object"]["event_id"];
    $user_id = $input["object"]["user_id"];
    $peer_id = $input["object"]["peer_id"];
    $payload = $input["object"]["payload"];

    vk_event_answer($event_id, $user_id, $peer_id, [
        "type" => "show_snackbar",
        "text" => "⏳ Обрабатываю..."
    ]);

    if (!$payload) {
        vk_send($user_id, "❌ Ошибка: неверный формат данных кнопки");
        exit("ok");
    }

    $action = $payload['a'] ?? '';
    $id = $payload['id'] ?? 0;

    switch ($action) {
        case 'server':
            $msg = get_server_info($id);
            vk_send($user_id, $msg);
            break;
        case 'stats_select':
            $kb = inline_stats_date_keyboard($id);
            vk_send($user_id, "Выберите дату для сервера ID $id:", $kb);
            break;
        case 'stats_date':
            $date = $payload['date'];
            $msg = get_server_stat_by_date($id, $date);
            vk_send($user_id, $msg);
            break;
        case 'back_to_stats':
            $kb = inline_stats_select_keyboard();
            vk_send($user_id, "Выберите сервер для получения статистики:", $kb);
            break;
        case 'dns':
            $msg = get_dns_records($id);
            vk_send($user_id, $msg);
            break;
        default:
            vk_send($user_id, "❌ Неизвестное действие: " . $action);
    }

    exit("ok");
}

// Обработка нового сообщения
if ($input["type"] == "message_new") {
    $user_id = $input["object"]["message"]["from_id"];
    $text = mb_strtolower(trim($input["object"]["message"]["text"]));
    
    if (!in_array($user_id, $allowed_users)) exit("ok");
    
    // Старт
    if ($text == "старт" || $text == "начать" || $text == "start") {
        vk_send($user_id, "✅ Бот активирован!\nИспользуйте кнопки ниже:", main_keyboard());
        exit("ok");
    }
    
    // Сервера
    if ($text == "📊 сервера" || $text == "сервера") {
        $msg = "";
        foreach ($vdsina_accounts as $acc) {
            $servers = api($acc["url"], $acc["token"], "/server");
            if (!$servers || $servers['status'] !== 'ok' || empty($servers['data'])) {
                $msg .= "❌ {$acc['name']}: нет серверов или ошибка\n\n";
                continue;
            }
            $msg .= "═══════ {$acc['name']} ═══════\n";
            foreach ($servers['data'] as $s) {
                $msg .= "🖥️ {$s['name']} (ID: {$s['id']})\n";
                $msg .= "Статус: " . ($s['status'] ?? 'неизвестно') . "\n";
                $msg .= "IP: " . ($s['ip']['ip'] ?? '—') . "\n";
                $msg .= "Дата окончания: " . ($s['end'] ?? '—') . "\n";
                $msg .= "План: " . ($s['server-plan']['name'] ?? '—') . "\n";
                $msg .= "Дата-центр: " . ($s['datacenter']['name'] ?? '—') . "\n";
                $msg .= "—————————————\n";
            }
            $msg .= "\n";
        }
        if (strlen($msg) > 4000) {
            $parts = str_split($msg, 4000);
            foreach ($parts as $part) vk_send($user_id, $part, main_keyboard());
        } else {
            vk_send($user_id, $msg ?: "⚠️ Нет данных о серверах", main_keyboard());
        }
        exit("ok");
    }
    
    // Баланс
    if ($text == "💰 баланс" || $text == "баланс") {
        $msg = "";
        foreach ($vdsina_accounts as $acc) {
            $b = api($acc["url"], $acc["token"], "/account.balance");
            if ($b && $b['status'] === 'ok' && isset($b['data'])) {
                $msg .= "{$acc['name']}:\n";
                $msg .= "💰 Реальный: {$b['data']['real']} {$acc['currency']}\n";
                if (!empty($b['data']['bonus']) && $b['data']['bonus'] > 0)
                    $msg .= "🎁 Бонусный: {$b['data']['bonus']} {$acc['currency']}\n";
                if (!empty($b['data']['partner']) && $b['data']['partner'] > 0)
                    $msg .= "🤝 Партнёрский: {$b['data']['partner']} {$acc['currency']}\n";
                $msg .= "\n";
            } else {
                $msg .= "{$acc['name']}: ❌ Ошибка получения баланса\n\n";
            }
        }
        vk_send($user_id, $msg ?: "⚠️ Нет данных о балансе", main_keyboard());
        exit("ok");
    }
    
    // IP адреса
    if ($text == "🌐 ip адреса" || $text == "ip" || $text == "ip адреса") {
        $msg = "";
        foreach ($vdsina_accounts as $acc) {
            $ips = api($acc["url"], $acc["token"], "/ip");
            if (!$ips || $ips['status'] !== 'ok' || empty($ips['data'])) {
                $msg .= "❌ {$acc['name']}: нет IP-адресов или ошибка\n\n";
                continue;
            }
            $msg .= "═══════ {$acc['name']} ═══════\n";
            foreach ($ips['data'] as $ip) {
                $msg .= "🌍 {$ip['ip']} (ID: {$ip['id']})\n";
                $msg .= "Тип: IPv{$ip['type']}\n";
                $msg .= "Хост: {$ip['host']}\n";
                $msg .= "Дата-центр: {$ip['datacenter']['name']}\n";
                $msg .= "—————————————\n";
            }
            $msg .= "\n";
        }
        vk_send($user_id, $msg ?: "⚠️ Нет данных об IP", main_keyboard());
        exit("ok");
    }
    
    // DNS домены
    if ($text == "📁 dns домены" || $text == "dns" || $text == "домены") {
        $msg = "";
        foreach ($vdsina_accounts as $acc) {
            $dns = api($acc["url"], $acc["token"], "/dns");
            if (!$dns || $dns['status'] !== 'ok' || empty($dns['data'])) {
                $msg .= "❌ {$acc['name']}: нет DNS-доменов или ошибка\n\n";
                continue;
            }
            $msg .= "═══════ {$acc['name']} ═══════\n";
            foreach ($dns['data'] as $dom) {
                $msg .= "🔹 {$dom['name']} (ID: {$dom['id']})\n";
                $msg .= "Статус: {$dom['status']}\n";
                $msg .= "Создан: {$dom['created']}\n";
                $msg .= "Окончание: {$dom['end']}\n";
                $msg .= "—————————————\n";
            }
            $msg .= "\n";
        }
        if (strlen($msg) > 4000) {
            $parts = str_split($msg, 4000);
            foreach ($parts as $part) vk_send($user_id, $part, main_keyboard());
        } else {
            vk_send($user_id, $msg ?: "⚠️ Нет данных о DNS", main_keyboard());
        }
        exit("ok");
    }
    
    // О сервере
    if ($text == "ℹ️ о сервере" || $text == "о сервере") {
        $servers = get_all_servers();
        if (empty($servers)) {
            vk_send($user_id, "❌ Нет доступных серверов.", main_keyboard());
        } else {
            $kb = inline_servers_keyboard();
            vk_send($user_id, "Выберите сервер для получения подробной информации:", $kb);
        }
        exit("ok");
    }
    
    // Статистика
    if ($text == "📈 статистика") {
        $servers = get_all_servers();
        if (empty($servers)) {
            vk_send($user_id, "❌ Нет доступных серверов.", main_keyboard());
        } else {
            $kb = inline_stats_select_keyboard();
            vk_send($user_id, "Выберите сервер для получения статистики:", $kb);
        }
        exit("ok");
    }
    
    // DNS
    if ($text == "📝 dns") {
        $zones = get_all_dns();
        if (empty($zones)) {
            vk_send($user_id, "❌ Нет доступных DNS-зон.", main_keyboard());
        } else {
            $kb = inline_dns_keyboard();
            vk_send($user_id, "Выберите DNS-зону для просмотра записей:", $kb);
        }
        exit("ok");
    }
    
    // Обновить
    if ($text == "🔄 обновить") {
        vk_send($user_id, "✅ Данные обновлены", main_keyboard());
        exit("ok");
    }
    
    // Помощь
    if ($text == "👀 помощь" || $text == "помощь") {
        $msg = "Бот для управления VDSina.\n\n";
        $msg .= "🔹 Кнопки внизу:\n";
        $msg .= "📊 Сервера – список всех серверов\n";
        $msg .= "💰 Баланс – баланс аккаунтов\n";
        $msg .= "🌐 IP адреса – список IP\n";
        $msg .= "📁 DNS домены – список DNS-зон\n";
        $msg .= "ℹ️ О сервере – подробная информация о сервере\n";
        $msg .= "📈 Статистика – графики нагрузки сервера\n";
        $msg .= "📝 DNS – просмотр DNS-записей\n";
        $msg .= "🔄 Обновить – обновить клавиатуру\n\n";
        $msg .= "Также можно вручную вводить команды:\n";
        $msg .= "сервер ID\n";
        $msg .= "статистика ID [дата_от] [дата_до]\n";
        $msg .= "dns ID";
        vk_send($user_id, $msg, main_keyboard());
        exit("ok");
    }
    
    // Ручные команды
    if (preg_match('/^сервер\s+(\d+)$/i', $text, $matches)) {
        $msg = get_server_info($matches[1]);
        vk_send($user_id, $msg, main_keyboard());
        exit("ok");
    }
    if (preg_match('/^(?:статистика|stat)\s+(\d+)(?:\s+(\d{4}-\d{2}-\d{2})\s+(\d{4}-\d{2}-\d{2}))?$/i', $text, $matches)) {
        $server_id = $matches[1];
        $date = $matches[2] ?? date('Y-m-d');
        $msg = get_server_stat_by_date($server_id, $date);
        vk_send($user_id, $msg, main_keyboard());
        exit("ok");
    }
    if (preg_match('/^dns\s+(\d+)$/i', $text, $matches)) {
        $msg = get_dns_records($matches[1]);
        vk_send($user_id, $msg, main_keyboard());
        exit("ok");
    }
    
    // Подсказка
    vk_send($user_id, "Для управления ботом используйте кнопки инлайн-меню, либо команды из списка ниже\n\n🔹 Детали сервера: `сервер ID`\n🔹 Статистика: `статистика ID [дата_от] [дата_до]`\n🔹 DNS записи: `dns ID`", main_keyboard());
    exit("ok");
}

echo "ok";