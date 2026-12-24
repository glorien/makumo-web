<?php
declare(strict_types=1);

// Tab-separated: time, user email, tag, file name, IP
const DOWNLOAD_LOG      = __DIR__ . '/../logs/downloads.log';
const DOWNLOAD_LOG_LOCK = __DIR__ . '/../logs/downloads.lock';

// Email and IP are replaced with "-" in entries older than this
const DOWNLOAD_LOG_RETENTION_DAYS = 90;

/**
 * Appends a download to the log and anonymises old entries if that is due.
 */
function log_download(array $asset): void {
    $log_dir = dirname(DOWNLOAD_LOG);
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0750, true);
    }

    $user = current_user();
    $line = implode("\t", [
        date('c'),
        $user['email'] ?? '-',
        $asset['tag'],
        $asset['name'],
        $_SERVER['REMOTE_ADDR'] ?? '-',
    ]) . PHP_EOL;

    // The lock is a separate file because anonymising replaces the log file itself
    $lock = fopen(DOWNLOAD_LOG_LOCK, 'c+');
    if ($lock !== false) {
        flock($lock, LOCK_EX);
    }
    file_put_contents(DOWNLOAD_LOG, $line, FILE_APPEND | LOCK_EX);
    if ($lock !== false) {
        fclose($lock); // also releases the lock
    }

    anonymise_old_downloads();
}

/**
 * Removes email and IP from log entries older than the retention period.
 * Runs at most once a day; the lock file holds the date of the last run.
 * Lines are never deleted, since local_download_counts() counts them.
 */
function anonymise_old_downloads(): void {
    $today = date('Y-m-d');
    if (!is_file(DOWNLOAD_LOG) || @file_get_contents(DOWNLOAD_LOG_LOCK) === $today) {
        return;
    }

    $lock = fopen(DOWNLOAD_LOG_LOCK, 'c+');
    if ($lock === false) {
        return;
    }
    // Check again under the lock: a parallel request may have done the work meanwhile
    if (flock($lock, LOCK_EX) && stream_get_contents($lock) !== $today && rewrite_download_log()) {
        ftruncate($lock, 0);
        rewind($lock);
        fwrite($lock, $today);
    }
    fclose($lock);
}

/**
 * Writes the anonymised log to a temporary file and swaps it in, so readers never see
 * a partial log and a failed write leaves the original untouched. Needs the lock.
 */
function rewrite_download_log(): bool {
    $cutoff = time() - DOWNLOAD_LOG_RETENTION_DAYS * 86400;
    $tmp    = DOWNLOAD_LOG . '.tmp';

    $in  = fopen(DOWNLOAD_LOG, 'r');
    $out = fopen($tmp, 'w');
    $ok  = $in !== false && $out !== false;

    while ($ok && ($line = fgets($in)) !== false) {
        $text = rtrim($line, "\r\n");
        $cols = explode("\t", $text);
        $time = strtotime($cols[0]);
        // An unreadable time counts as old
        if ($time === false || $time < $cutoff) {
            foreach ([1, 4] as $i) {
                if (isset($cols[$i])) {
                    $cols[$i] = '-';
                }
            }
            $line = implode("\t", $cols) . substr($line, strlen($text));
        }
        $ok = fwrite($out, $line) === strlen($line);
    }

    if ($in !== false) {
        fclose($in);
    }
    if ($out !== false) {
        $ok = fclose($out) && $ok;
    }

    if ($ok) {
        chmod($tmp, fileperms(DOWNLOAD_LOG) & 0777);
        $ok = rename($tmp, DOWNLOAD_LOG);
    }
    if (!$ok) {
        @unlink($tmp);
    }
    return $ok;
}
