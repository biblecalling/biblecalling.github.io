<?php
/**
 * Idempotent Daily Devotional Dispatcher (Push + Email)
 * Schedule via Hostinger Cron Job at 08:00 America/New_York.
 *
 * Usage:
 *   CLI: php /home/uXXXX/domains/biblecallingdailydevotional.com/public_html/cron/send-daily.php
 *   Dry Run: php .../cron/send-daily.php --dry-run
 */

$isCli = (php_sapi_name() === 'cli');
$dryRun = ($isCli && in_array('--dry-run', $argv ?? [], true)) || (!$isCli && isset($_GET['dry_run']) && $_GET['dry_run'] === '1');

$tz = new DateTimeZone('America/New_York');
$now = new DateTime('now', $tz);
$today = $now->format('Y-m-d');

$rootDir = dirname(__DIR__);
$manifestPath = $rootDir . '/data/devotionals.json';
$logPath = __DIR__ . '/dispatch-log.json';
$configPath = __DIR__ . '/config.php';

// Load optional config.php (for OneSignal / Brevo API keys)
$config = file_exists($configPath) ? require $configPath : [];

$onesignalAppId  = getenv('ONESIGNAL_APP_ID')  ?: ($config['onesignal_app_id'] ?? '');
$onesignalApiKey = getenv('ONESIGNAL_API_KEY') ?: ($config['onesignal_api_key'] ?? '');
$brevoApiKey     = getenv('BREVO_API_KEY')     ?: ($config['brevo_api_key'] ?? '');
$brevoListId     = getenv('BREVO_LIST_ID')     ?: ($config['brevo_list_id'] ?? '');
$senderEmail     = getenv('SENDER_EMAIL')      ?: ($config['sender_email'] ?? 'hello@biblecallingdailydevotional.com');
$senderName      = getenv('SENDER_NAME')       ?: ($config['sender_name'] ?? 'Bible Calling');

// 1. Read data/devotionals.json and find ONLY today's entry
if (!file_exists($manifestPath)) {
    fwrite(STDERR, "Manifest not found: $manifestPath\n");
    exit(1);
}
$devotionals = json_decode(file_get_contents($manifestPath), true);
if (!is_array($devotionals)) {
    fwrite(STDERR, "Invalid JSON in $manifestPath\n");
    exit(1);
}

$todayPost = null;
foreach ($devotionals as $item) {
    if (($item['date'] ?? '') === $today) {
        $todayPost = $item;
        break;
    }
}

if (!$todayPost) {
    echo "[$today] No devotional scheduled for today. Exiting cleanly.\n";
    exit(0);
}

// 2. Check cron/dispatch-log.json for idempotency
$log = [];
if (file_exists($logPath)) {
    $decodedLog = json_decode(file_get_contents($logPath), true);
    if (is_array($decodedLog)) {
        $log = $decodedLog;
    }
}

$alreadySentPush  = !empty($log[$today]['push_sent_at']);
$alreadySentEmail = !empty($log[$today]['email_sent_at']);

if ($alreadySentPush && $alreadySentEmail) {
    echo "[$today] Push and Email already dispatched for '{$todayPost['title']}'. Skipping.\n";
    exit(0);
}

echo "[$today] Target devotional: {$todayPost['title']} ({$todayPost['url']})\n";
if ($dryRun) {
    echo "[DRY RUN] Would send:\n";
    echo "  - Push:  " . ($alreadySentPush ? 'SKIP (already sent)' : 'SEND') . "\n";
    echo "  - Email: " . ($alreadySentEmail ? 'SKIP (already sent)' : 'SEND') . "\n";
    exit(0);
}

// Helper for JSON POST via cURL
function httpPostJson($url, $headers, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['status' => $status, 'body' => $response, 'error' => $err];
}

$log[$today] = $log[$today] ?? ['url' => $todayPost['url'], 'title' => $todayPost['title']];

// 3. Send 1 Push Notification (OneSignal)
if (!$alreadySentPush) {
    if ($onesignalAppId && $onesignalApiKey) {
        $pushRes = httpPostJson(
            'https://onesignal.com/api/v1/notifications',
            ['Authorization: Basic ' . $onesignalApiKey],
            [
                'app_id' => $onesignalAppId,
                'included_segments' => ['Subscribed Users'],
                'headings' => ['en' => $todayPost['title']],
                'contents' => ['en' => $todayPost['excerpt'] ?: 'Read today\'s companion reflection on Bible Calling.'],
                'url' => $todayPost['url'],
            ]
        );
        if ($pushRes['status'] >= 200 && $pushRes['status'] < 300) {
            $log[$today]['push_sent_at'] = $now->format(DateTime::ATOM);
            echo "[$today] Push notification sent.\n";
        } else {
            echo "[$today] Push error (HTTP {$pushRes['status']}): {$pushRes['body']} {$pushRes['error']}\n";
        }
    } else {
        echo "[$today] Push skipped: ONESIGNAL_APP_ID / ONESIGNAL_API_KEY not configured.\n";
    }
}

// 4. Send 1 Email Blast (Brevo)
if (!$alreadySentEmail) {
    if ($brevoApiKey && $brevoListId) {
        $emailRes = httpPostJson(
            'https://api.brevo.com/v3/emailCampaigns',
            ['api-key: ' . $brevoApiKey],
            [
                'name' => 'Daily Devotional - ' . $today,
                'subject' => $todayPost['title'],
                'sender' => ['name' => $senderName, 'email' => $senderEmail],
                'type' => 'classic',
                'htmlContent' => "<h2>{$todayPost['title']}</h2><p>{$todayPost['excerpt']}</p><p><a href=\"{$todayPost['url']}\">Read Today's Devotional &rarr;</a></p>",
                'recipients' => ['listIds' => [(int)$brevoListId]],
                'sendNow' => true,
            ]
        );
        if ($emailRes['status'] >= 200 && $emailRes['status'] < 300) {
            $log[$today]['email_sent_at'] = $now->format(DateTime::ATOM);
            echo "[$today] Email campaign sent.\n";
        } else {
            echo "[$today] Email error (HTTP {$emailRes['status']}): {$emailRes['body']} {$emailRes['error']}\n";
        }
    } else {
        echo "[$today] Email skipped: BREVO_API_KEY / BREVO_LIST_ID not configured.\n";
    }
}

// 5. Atomically write dispatch-log.json
$tmpPath = $logPath . '.tmp';
file_put_contents($tmpPath, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
rename($tmpPath, $logPath);
echo "[$today] Updated dispatch-log.json.\n";
