<?php
/**
 * Protected JSON-over-PHP file storage with advisory file locking.
 * Every data file begins with a PHP `exit` guard so direct HTTP access
 * (even on PHP's built-in dev server) returns 403 Forbidden with no data leaked.
 */

if (date_default_timezone_get() !== 'Asia/Kolkata') {
    date_default_timezone_set('Asia/Kolkata');
}

const STORE_GUARD = "<?php http_response_code(403); exit('Forbidden'); ?>\n";

function storePath(string $name): string
{
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $name);
    return __DIR__ . '/../data/' . $safe . '.json.php';
}

function storeRead(string $name, array $default = []): array
{
    $path = storePath($name);
    if (!is_file($path)) {
        return $default;
    }

    $fp = @fopen($path, 'rb');
    if (!$fp) {
        return $default;
    }

    $data = $default;
    if (flock($fp, LOCK_SH)) {
        $raw = stream_get_contents($fp);
        flock($fp, LOCK_UN);
        if (is_string($raw)) {
            $pos = strpos($raw, "\n");
            $json = $pos !== false ? substr($raw, $pos + 1) : $raw;
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
    }
    fclose($fp);
    return $data;
}

function storeWrite(string $name, array $data): bool
{
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        error_log('[MPTC Store] Data directory is not writable: ' . $dir);
        return false;
    }

    $path = storePath($name);
    $payload = STORE_GUARD . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    $fp = @fopen($path, 'cb');
    if (!$fp) {
        error_log('[MPTC Store] Cannot open for writing: ' . $path);
        return false;
    }

    $ok = false;
    if (flock($fp, LOCK_EX)) {
        ftruncate($fp, 0);
        rewind($fp);
        $written = fwrite($fp, $payload);
        fflush($fp);
        flock($fp, LOCK_UN);
        $ok = ($written !== false && $written === strlen($payload));
        if (!$ok) {
            error_log('[MPTC Store] Incomplete write: ' . $path);
        }
    } else {
        error_log('[MPTC Store] Could not lock for writing: ' . $path);
    }
    fclose($fp);
    return $ok;
}

/**
 * Update a store atomically via callback under exclusive lock.
 */
function storeUpdate(string $name, callable $callback, array $default = []): array
{
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        error_log('[MPTC Store] Data directory is not writable: ' . $dir);
        return $default;
    }

    $path = storePath($name);
    $fp = @fopen($path, 'c+b');
    if (!$fp) {
        error_log('[MPTC Store] Cannot open for update: ' . $path);
        return $default;
    }

    $updated = $default;
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $current = $default;
        if (is_string($raw) && $raw !== '') {
            $pos = strpos($raw, "\n");
            $json = $pos !== false ? substr($raw, $pos + 1) : $raw;
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $current = $decoded;
            }
        }

        $updated = $callback($current);
        $payload = STORE_GUARD . json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        ftruncate($fp, 0);
        rewind($fp);
        $written = fwrite($fp, $payload);
        fflush($fp);
        flock($fp, LOCK_UN);
        if ($written === false || $written !== strlen($payload)) {
            error_log('[MPTC Store] Incomplete update write: ' . $path);
        }
    } else {
        error_log('[MPTC Store] Could not lock for update: ' . $path);
    }
    fclose($fp);
    return $updated;
}
