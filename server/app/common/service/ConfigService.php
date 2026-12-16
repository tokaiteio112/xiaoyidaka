<?php
declare(strict_types=1);

namespace app\common\service;

use think\facade\Cache;
use think\facade\Db;

/**
 * 系统配置读写（sys_config 表），带缓存
 */
class ConfigService
{
    protected const CACHE_KEY = 'sys_config_all';
    protected const CACHE_TTL = 300;

    /** @var array<string,string> */
    protected array $items = [];

    public function all(): array
    {
        if ($this->items) {
            return $this->items;
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $this->items = $cached;
        }

        $rows = Db::name('sys_config')->field('cfg_key,cfg_value')->select()->toArray();
        $items = [];
        foreach ($rows as $row) {
            $items[$row['cfg_key']] = $row['cfg_value'];
        }

        Cache::set(self::CACHE_KEY, $items, self::CACHE_TTL);
        return $this->items = $items;
    }

    public function get(string $key, string $default = ''): string
    {
        $all = $this->all();
        return isset($all[$key]) && $all[$key] !== '' ? (string) $all[$key] : $default;
    }

    public function set(string $key, string $value): void
    {
        $exists = Db::name('sys_config')->where('cfg_key', $key)->find();
        if ($exists) {
            Db::name('sys_config')->where('cfg_key', $key)->update(['cfg_value' => $value]);
        } else {
            Db::name('sys_config')->insert(['cfg_key' => $key, 'cfg_value' => $value, 'cfg_group' => 'site']);
        }
        Cache::delete(self::CACHE_KEY);
        $this->items = [];
    }

    public function flush(): void
    {
        Cache::delete(self::CACHE_KEY);
        $this->items = [];
    }

    /**
     * 易班配置，优先 .env，其次数据库
     */
    public function yiban(): array
    {
        $cfg = config('integration.yiban');

        return [
            'app_id'        => $this->envOrDb('YIBAN_APP_ID', 'app_id', (string) $cfg['app_id']),
            'app_secret'    => $this->envOrDb('YIBAN_APP_SECRET', 'app_secret', (string) $cfg['app_secret']),
            'callback'      => $this->envOrDb('YIBAN_CALLBACK', 'callback', (string) $cfg['callback']),
            'station_url'   => $this->envOrDb('YIBAN_STATION_URL', 'station_url', (string) ($cfg['station_url'] ?? '')),
            'school_id'     => $this->envOrDb('YIBAN_SCHOOL_ID', 'school_id', (string) $cfg['school_id']),
            'mock'          => (bool) ($cfg['mock'] ?? false),
            'authorize_url' => $cfg['authorize_url'],
            'token_url'     => $cfg['token_url'],
            'user_url'      => $cfg['user_url'],
            'verify_me_url' => $cfg['verify_me_url'] ?? 'https://openapi.yiban.cn/user/verify_me',
            'drivers'       => $cfg['drivers'],
        ];
    }

    protected function envOrDb(string $envKey, string $dbKey, string $fallback): string
    {
        $env = (string) env($envKey, '');
        if ($env !== '') {
            return $env;
        }
        $db = $this->get($dbKey, '');
        return $db !== '' ? $db : $fallback;
    }
}
