<?php
/**
 * Date-gated RSS 2.0 Feed for Bible Calling
 * Reads data/devotionals.json and exposes ONLY entries where date <= today (America/New_York).
 * Prevents future bulk-uploaded devotionals from triggering RSS-to-Push or RSS-to-Email tools early.
 */
header('Content-Type: application/rss+xml; charset=UTF-8');

$tz = new DateTimeZone('America/New_York');
$today = (new DateTime('now', $tz))->format('Y-m-d');

$jsonPath = __DIR__ . '/data/devotionals.json';
$items = [];
if (file_exists($jsonPath)) {
    $decoded = json_decode(file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
        foreach ($decoded as $item) {
            if (!empty($item['date']) && $item['date'] <= $today) {
                $items[] = $item;
            }
        }
    }
}

usort($items, function ($a, $b) {
    return strcmp($b['date'], $a['date']);
});
$items = array_slice($items, 0, 20);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title>Bible Calling — Daily Christian Devotionals</title>
    <link>https://biblecallingdailydevotional.com/</link>
    <description>Daily companion reflections, KJV Scripture, and prayers.</description>
    <language>en-us</language>
    <atom:link href="https://biblecallingdailydevotional.com/feed.php" rel="self" type="application/rss+xml" />
    <?php foreach ($items as $item): ?>
    <item>
      <title><?php echo htmlspecialchars($item['title'], ENT_XML1, 'UTF-8'); ?></title>
      <link><?php echo htmlspecialchars($item['url'], ENT_XML1, 'UTF-8'); ?></link>
      <guid isPermaLink="true"><?php echo htmlspecialchars($item['url'], ENT_XML1, 'UTF-8'); ?></guid>
      <pubDate><?php echo (new DateTime($item['date'] . ' 08:00:00', $tz))->format(DATE_RSS); ?></pubDate>
      <description><?php echo htmlspecialchars($item['excerpt'] ?? '', ENT_XML1, 'UTF-8'); ?></description>
    </item>
    <?php endforeach; ?>
  </channel>
</rss>
