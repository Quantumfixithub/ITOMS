<?php
namespace ITOMS;
class MonitoringService {
    /** Run ONE check now. This is an on-demand check, not continuous monitoring. */
    public static function check(array $svc, string $source = 'manual'): array {
        $started = microtime(true); $status = null; $error = null; $ssl = null;
        $url = $svc['url']; $hops = 0;
        if (!function_exists('curl_init')) { $error = 'PHP cURL extension is not available on this host.'; }
        else {
            while (true) {
                $g = UrlGuard::validate($url);
                if (!$g['ok']) { $error = $g['error']; break; }
                // Shared hosts often ship PHP without a CA list, which makes every HTTPS site look down. Try our bundled list first;
                // if that cannot verify the site, try the host's own list before giving up (the two lists are not identical).
                $ca = ITOMS_ROOT . '/lib/cacert.pem'; $loc = null; $error = null;
                foreach (is_file($ca) ? [$ca, null] : [null] as $try) {
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => max(2, (int)$svc['timeout_seconds']),
                        CURLOPT_CONNECTTIMEOUT => min(5, (int)$svc['timeout_seconds']), CURLOPT_USERAGENT => 'ITOMS-Monitor/1.0', CURLOPT_MAXFILESIZE => 1048576,
                        CURLOPT_RESOLVE => [$g['host'] . ':' . $g['port'] . ':' . $g['ip']], // pin validated IP: defeats DNS rebinding
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                        CURLOPT_HEADER => false, CURLOPT_WRITEFUNCTION => static fn($c, $d) => strlen($d),
                    ]);
                    if ($try) { curl_setopt($ch, CURLOPT_CAINFO, $try); }
                    $loc = null;
                    curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } return strlen($h); });
                    curl_exec($ch); $errno = curl_errno($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) ?: null; $error = null;
                    if ($errno && !($errno === 23 || $errno === 63)) {
                        $error = mb_substr(curl_error($ch), 0, 150); $status = null;
                        if (in_array($errno, [60, 77], true)) { $error .= ' Check the site for an incomplete certificate chain: browsers hide this.'; }
                    }
                    curl_close($ch);
                    if (!in_array($errno, [60, 77], true)) { break; }
                }
                if ($status && $status >= 300 && $status < 400 && $loc && $hops < 3 && (int)$svc['expected_status'] !== $status) {
                    $url = self::absolutize($url, $loc); $hops++; continue;
                }
                break;
            }
            if (!$error && str_starts_with(strtolower($svc['url']), 'https://')) { $ssl = self::sslExpiry($svc['url']); }
        }
        $ms = (int)round((microtime(true) - $started) * 1000);
        $state = 'down';
        if (!$error && $status === (int)$svc['expected_status']) { $state = $ms > (int)$svc['degraded_ms'] ? 'degraded' : 'operational'; }
        elseif (!$error) { $error = 'Expected HTTP ' . $svc['expected_status'] . ' but received ' . $status; }
        return self::record($svc, $state, $status, $ms, $error, $source, $ssl);
    }
    private static function absolutize(string $base, string $loc): string {
        if (preg_match('#^https?://#i', $loc)) { return $loc; }
        $p = parse_url($base); $o = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        return $o . (str_starts_with($loc, '/') ? $loc : '/' . $loc);
    }
    private static function sslExpiry(string $url): ?string {
        try {
            $g = UrlGuard::validate($url); if (!$g['ok']) { return null; }
            $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $g['host']]]);
            $s = @stream_socket_client('ssl://' . $g['ip'] . ':' . $g['port'], $en, $es, 5, STREAM_CLIENT_CONNECT, $ctx);
            if (!$s) { return null; }
            $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null; fclose($s);
            $i = $cert ? openssl_x509_parse($cert) : null; return $i ? gmdate('Y-m-d H:i:s', $i['validTo_time_t']) : null;
        } catch (\Throwable) { return null; }
    }
    /** Store a result (manual, external ingest) and handle incident open/close. */
    public static function record(array $svc, string $state, ?int $http, ?int $ms, ?string $error, string $source, ?string $ssl = null, ?string $at = null): array {
        $at ??= now_utc();
        return Database::transaction(function () use ($svc, $state, $http, $ms, $error, $source, $ssl, $at) {
            Database::insert('uptime_checks', ['service_id' => $svc['id'], 'checked_at' => $at, 'state' => $state, 'http_status' => $http, 'response_ms' => $ms, 'error' => $error ? mb_substr($error, 0, 255) : null, 'source' => $source]);
            $upd = ['current_state' => $state, 'last_checked_at' => $at, 'last_check_source' => $source];
            if ($ssl) { $upd['ssl_expires_at'] = $ssl; }
            Database::update('monitored_services', $upd, 'id=?', [$svc['id']]);
            $open = Database::one('SELECT * FROM incidents WHERE service_id=? AND status<>"resolved" ORDER BY id DESC LIMIT 1', [$svc['id']]);
            if ($state === 'down' && !$open) {
                $iid = Database::insert('incidents', ['service_id' => $svc['id'], 'title' => $svc['name'] . ' is unreachable', 'severity' => 'major', 'auto_opened' => 1, 'started_at' => $at]);
                Database::insert('incident_updates', ['incident_id' => $iid, 'status' => 'investigating', 'message' => 'Automatically opened: ' . ($error ?: 'check failed')]);
                Database::insert('monitoring_alerts', ['service_id' => $svc['id'], 'incident_id' => $iid, 'kind' => 'down', 'message' => $svc['name'] . ' is down']);
                NotificationService::notifyPermission('monitoring.manage', 'Service down: ' . $svc['name'], (string)$error, '/monitoring/' . $svc['id']);
            } elseif ($state === 'operational' && $open) {
                Database::update('incidents', ['status' => 'resolved', 'resolved_at' => $at], 'id=?', [$open['id']]);
                Database::insert('incident_updates', ['incident_id' => $open['id'], 'status' => 'resolved', 'message' => 'Recovered: service answered normally.']);
                Database::insert('monitoring_alerts', ['service_id' => $svc['id'], 'incident_id' => $open['id'], 'kind' => 'recovered', 'message' => $svc['name'] . ' recovered']);
                NotificationService::notifyPermission('monitoring.manage', 'Service recovered: ' . $svc['name'], '', '/monitoring/' . $svc['id']);
            }
            return ['state' => $state, 'http_status' => $http, 'response_ms' => $ms, 'error' => $error];
        });
    }
    /** Availability from recorded checks only. 'down' checks count against; degraded counts as up. */
    public static function uptime(int $serviceId, int $days = 30): array {
        $r = Database::one('SELECT COUNT(*) total, SUM(state<>"down") up, AVG(response_ms) avg_ms, MIN(checked_at) first_at, MAX(checked_at) last_at FROM uptime_checks WHERE service_id=? AND checked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)', [$serviceId, $days]);
        $total = (int)$r['total'];
        return ['checks' => $total, 'percent' => $total ? round(((int)$r['up'] / $total) * 100, 2) : null, 'avg_ms' => $total ? (int)round((float)$r['avg_ms']) : null, 'first' => $r['first_at'], 'last' => $r['last_at'], 'days' => $days];
    }
    public static function newToken(int $serviceId): string {
        $t = bin2hex(random_bytes(24));
        Database::update('monitored_services', ['ingest_token_hash' => hash('sha256', $t)], 'id=?', [$serviceId]); return $t;
    }
}
