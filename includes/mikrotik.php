<?php
// ============================================
// KADILI NET - MikroTik Helper
// ============================================

require_once __DIR__ . '/../vendor/routeros/Client.php';

use RouterOS\Client;
use RouterOS\Query;

class MikroTik {

    public static function connect(array $router): ?Client {
        try {
            $client = new Client([
                'host'    => $router['host'],
                'user'    => $router['username'],
                'pass'    => $router['password'],
                'port'    => (int)($router['port'] ?? 8728),
                'timeout' => 8,
            ]);
            return $client;
        } catch (\Exception $e) {
            error_log("MikroTik connect error [{$router['host']}]: " . $e->getMessage());
            return null;
        }
    }

    public static function testConnection(array $router): bool {
        $client = self::connect($router);
        if (!$client) return false;
        try {
            $res = $client->qr(new Query('/system/identity/print'));
            return !empty($res);
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function addHotspotUser(array $router, array $userData): bool {
        $client = self::connect($router);
        if (!$client) return false;

        try {
            $query = (new Query('/ip/hotspot/user/add'))
                ->equal('name', $userData['username'])
                ->equal('password', $userData['password'])
                ->equal('profile', $userData['profile'])
                ->equal('comment', $userData['comment'] ?? 'KADILI NET');

            if (!empty($userData['limit-uptime'])) {
                $query->equal('limit-uptime', $userData['limit-uptime']);
            }

            $client->query($query)->read();
            return true;
        } catch (\Exception $e) {
            error_log("MikroTik addUser error: " . $e->getMessage());
            return false;
        }
    }

    public static function removeHotspotUser(array $router, string $username): bool {
        $client = self::connect($router);
        if (!$client) return false;

        try {
            $users = $client->query('/ip/hotspot/user/print', [['name', $username]])->read();
            if (empty($users)) return false;
            $id = $users[0]['.id'] ?? null;
            if (!$id) return false;

            $client->query((new Query('/ip/hotspot/user/remove'))->equal('.id', $id))->read();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function getActiveUsers(array $router): array {
        $client = self::connect($router);
        if (!$client) return [];

        try {
            return $client->qr(new Query('/ip/hotspot/active/print'));
        } catch (\Exception $e) {
            return [];
        }
    }

    public static function getProfiles(array $router): array {
        $client = self::connect($router);
        if (!$client) return [];

        try {
            return $client->qr(new Query('/ip/hotspot/user/profile/print'));
        } catch (\Exception $e) {
            return [];
        }
    }

    public static function addVoucher(array $router, string $code, string $profile, int $durationSeconds): bool {
        $client = self::connect($router);
        if (!$client) return false;

        try {
            $hours = ceil($durationSeconds / 3600);
            $query = (new Query('/ip/hotspot/user/add'))
                ->equal('name', $code)
                ->equal('password', $code)
                ->equal('profile', $profile)
                ->equal('limit-uptime', $hours . 'h')
                ->equal('comment', 'KADILI NET Voucher');

            $client->query($query)->read();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function loginUser(array $router, string $ip, string $username, string $password): bool {
        $client = self::connect($router);
        if (!$client) return false;

        try {
            $query = (new Query('/ip/hotspot/active/login'))
                ->equal('ip', $ip)
                ->equal('user', $username)
                ->equal('password', $password);
            $client->query($query)->read();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function getRouterIdentity(array $router): ?string {
        $client = self::connect($router);
        if (!$client) return null;

        try {
            $res = $client->qr(new Query('/system/identity/print'));
            return $res[0]['name'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function getResourceInfo(array $router): array {
        $client = self::connect($router);
        if (!$client) return [];

        try {
            $res = $client->qr(new Query('/system/resource/print'));
            return $res[0] ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }
}
