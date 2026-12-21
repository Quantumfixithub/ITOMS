<?php
namespace ITOMS;
/** SSRF protection: only public http(s) endpoints on standard ports may be monitored. */
class UrlGuard {
    const PORTS = [80, 443, 8080, 8443];
    /** @return array{ok:bool,error?:string,host?:string,port?:int,ip?:string,scheme?:string} */
    public static function validate(string $url): array {
        $p = parse_url($url);
        if (!$p || empty($p['host']) || empty($p['scheme'])) { return ['ok' => false, 'error' => 'Not a valid URL.']; }
        $scheme = strtolower($p['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) { return ['ok' => false, 'error' => 'Only http and https URLs are allowed.']; }
        if (isset($p['user']) || isset($p['pass'])) { return ['ok' => false, 'error' => 'URLs with embedded credentials are not allowed.']; }
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, self::PORTS, true)) { return ['ok' => false, 'error' => 'Port ' . $port . ' is not allowed (use 80, 443, 8080 or 8443).']; }
        $host = strtolower(trim($p['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) { return ['ok' => false, 'error' => 'Local hostnames are not allowed.']; }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) { $ips = [$host]; }
        else {
            foreach (@dns_get_record($host, DNS_A) ?: [] as $r) { $ips[] = $r['ip']; }
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) { $ips[] = $r['ipv6']; }
            if (!$ips && ($l = @gethostbynamel($host))) { $ips = $l; }
        }
        if (!$ips) { return ['ok' => false, 'error' => 'Hostname could not be resolved.']; }
        foreach ($ips as $ip) { if (!self::isPublic($ip)) { return ['ok' => false, 'error' => 'Hostname resolves to a private or reserved address.']; } }
        return ['ok' => true, 'host' => $host, 'port' => $port, 'ip' => $ips[0], 'scheme' => $scheme];
    }
    public static function isPublic(string $ip): bool {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { return false; }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            foreach (['100.64.0.0/10', '169.254.0.0/16', '127.0.0.0/8', '0.0.0.0/8', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4'] as $c) {
                [$net, $bits] = explode('/', $c); $mask = -1 << (32 - (int)$bits);
                if (($n & $mask) === (ip2long($net) & $mask)) { return false; }
            }
        } else {
            $l = strtolower($ip);
            if ($l === '::1' || $l === '::' || str_starts_with($l, 'fe8') || str_starts_with($l, 'fe9') || str_starts_with($l, 'fea') || str_starts_with($l, 'feb') || str_starts_with($l, 'fc') || str_starts_with($l, 'fd') || str_starts_with($l, 'ff')) { return false; }
            if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/', $l, $m)) { return self::isPublic($m[1]); }
        }
        return true;
    }
}
