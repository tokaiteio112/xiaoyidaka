<?php
declare(strict_types=1);

namespace app\common\support;

/**
 * 极简 HTTP 客户端（依赖 curl 扩展）
 */
final class Http
{
    public static function get(string $url, array $query = [], int $timeout = 10): array
    {
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }
        return self::request('GET', $url, null, $timeout);
    }

    public static function post(string $url, array $body = [], int $timeout = 10): array
    {
        return self::request('POST', $url, $body, $timeout);
    }

    /**
     * @return array{status:int, body:string, json:mixed}
     */
    public static function request(string $method, string $url, ?array $body, int $timeout): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body ?? []));
        }

        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new ApiException(ApiCode::SERVER_ERROR, '网络请求失败：' . $error);
        }

        return [
            'status' => $status,
            'body'   => (string) $raw,
            'json'   => json_decode((string) $raw, true),
        ];
    }
}
