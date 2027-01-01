# Scheduled Daily Notifications (8:00 AM America/New_York)

This setup decouples push notifications and email blasts from file uploads so bulk-uploading 30 devotionals at once **never** triggers 30 notifications in a single day.

## How It Works
1. **`data/devotionals.json`**: Central manifest of all devotionals (`date`, `title`, `excerpt`, `url`, `image`).
2. **`feed.xml` & `feed.php`**: Both feeds strictly filter entries to `date <= today` (`America/New_York`), so future devotionals are never exposed to RSS-to-Push or RSS-to-Email tools early.
3. **`cron/send-daily.php`**: Runs once daily at 8:00 AM Eastern, finds **only** today's devotional, checks `cron/dispatch-log.json` to prevent duplicates, sends 1 push + 1 email, and logs the timestamp.

## Hostinger hPanel Cron Job Setup
1. Open **Hostinger hPanel → Advanced → Cron Jobs**.
2. Create a **Custom** Cron Job:
   - **Minute**: `0`
   - **Hour**: `13` *(8:00 AM EST = 13:00 UTC; or `12` during EDT)*
   - **Day**: `*`
   - **Month**: `*`
   - **Weekday**: `*`
   - **Command**:
     ```bash
     /usr/bin/php /home/YOUR_HOSTINGER_USER/domains/biblecallingdailydevotional.com/public_html/cron/send-daily.php
     ```
3. **Dry-Run Test** (safe, sends nothing):
   ```bash
   /usr/bin/php /home/YOUR_HOSTINGER_USER/domains/biblecallingdailydevotional.com/public_html/cron/send-daily.php --dry-run
   ```
