<?php

namespace App\Services;

class SharedApplePassword
{
    private const API_URL = 'https://appleid.prinsesireneschool.nl/shareapi/prinsesireneschool';

    public static function apply(array $groups, $level, callable $fetch = null): array
    {
        $apple = $groups['AppleID'] ?? null;
        if (!is_array($apple) || ($apple['show'] ?? false) !== true) {
            return $groups;
        }
        $eligible = false;
        foreach ($apple as $entry) {
            if (is_array($entry) && (int) $level >= (int) ($entry['class'] ?? 0)) {
                $eligible = true;
                break;
            }
        }
        if (!$eligible) return $groups;

        try {
            if ($fetch !== null) {
                $body = $fetch();
            } else {
                $context = stream_context_create([
                    'http' => [
                        'timeout' => 5,
                        'follow_location' => 0,
                        'header' => "Accept: application/json\r\n",
                    ],
                    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
                ]);
                $body = @file_get_contents(self::API_URL, false, $context, 0, 1048577);
            }
            if (!is_string($body) || strlen($body) > 1048576) return $groups;
            $data = json_decode($body, true);
            if (!is_array($data) || !isset($data['accounts']) || !is_array($data['accounts'])) {
                return $groups;
            }
            $passwords = [];
            foreach ($data['accounts'] as $account) {
                if (!is_array($account) || !is_string($account['username'] ?? null)
                    || !is_string($account['password'] ?? null)
                    || $account['password'] === '' || strlen($account['password']) > 1024) {
                    continue;
                }
                $name = strtolower(trim($account['username']));
                if ($name !== '') $passwords[$name] = $account['password'];
            }
            foreach ($apple as $key => $entry) {
                if (!is_array($entry) || !is_string($entry['account'] ?? null)
                    || (int) $level < (int) ($entry['class'] ?? 0)) continue;
                $name = strtolower(trim($entry['account']));
                if (isset($passwords[$name])) {
                    $groups['AppleID'][$key]['passwd'] = $passwords[$name];
                }
            }
        } catch (\Throwable $error) {
            // Keep the configured values on upstream failure; never log credentials.
        }
        return $groups;
    }
}
