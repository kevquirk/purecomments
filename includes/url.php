<?php
declare(strict_types=1);

if (!function_exists('pc_normalize_base_path')) {
    function pc_normalize_base_path(string $path): string
    {
        $normalized = '/' . trim(str_replace('\\', '/', $path), '/');
        if ($normalized === '/') {
            return '';
        }

        return rtrim($normalized, '/');
    }
}

if (!function_exists('pc_base_path')) {
    function pc_base_path(?array $config = null): string
    {
        $configured = '';
        if (is_array($config)) {
            $configured = trim((string)($config['app_base_path'] ?? ''));
        }

        if ($configured !== '') {
            return pc_normalize_base_path($configured);
        }

        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName === '') {
            return '';
        }

        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.') {
            $dir = '';
        }

        $dir = rtrim($dir, '/');
        if (str_ends_with($dir, '/api')) {
            $dir = substr($dir, 0, -4);
        }

        return pc_normalize_base_path($dir);
    }
}

if (!function_exists('pc_url')) {
    function pc_url(string $path, ?array $config = null): string
    {
        $basePath = pc_base_path($config);
        $normalizedPath = '/' . ltrim($path, '/');

        if ($normalizedPath === '/') {
            return $basePath === '' ? '/' : ($basePath . '/');
        }

        return $basePath . $normalizedPath;
    }
}

if (!function_exists('pc_ip_in_cidr')) {
    function pc_ip_in_cidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$subnet, $prefixRaw] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $prefix = (int)$prefixRaw;
        $maxPrefix = strlen($ipBin) * 8;
        if ($prefix < 0 || $prefix > $maxPrefix) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $remBits = $prefix % 8;
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }
        if ($remBits > 0) {
            $mask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('pc_get_client_ip')) {
    /**
     * Resolve the client IP address, trusting CF-Connecting-IP only when
     * REMOTE_ADDR belongs to Cloudflare's published edge proxy ranges.
     */
    function pc_get_client_ip(): string
    {
        $remoteAddr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteAddr === '') {
            return 'unknown';
        }

        $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cfIp === '' || filter_var($cfIp, FILTER_VALIDATE_IP) === false) {
            return $remoteAddr;
        }

        $cloudflareCidrs = [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ];

        foreach ($cloudflareCidrs as $cidr) {
            if (pc_ip_in_cidr($remoteAddr, $cidr)) {
                return $cfIp;
            }
        }

        return $remoteAddr;
    }
}
