<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\service\ConfigService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use think\Response;

/**
 * 打卡设置（全局参数，校级）
 */
class Config
{
    /** 允许改的键，防止前端塞任意 cfg_key */
    private const EDITABLE = [
        'name', 'school_name', 'logo',
        'max_images', 'content_required', 'community_enabled',
    ];

    /** 敏感项：只回传是否已填，不回传原值 */
    private const SENSITIVE = ['app_secret'];

    public function read(): Response
    {
        $service = new ConfigService();
        $yiban   = $service->yiban();

        $items = [];
        foreach (self::EDITABLE as $key) {
            $items[$key] = $service->get($key, '');
        }

        return Api::ok([
            'items' => $items,
            // 易班配置：AppID 可以回显，Secret 只告诉前端「填没填」
            'yiban' => [
                'app_id'         => (string) $yiban['app_id'],
                'app_secret_set' => (string) $yiban['app_secret'] !== '',
                'callback'       => (string) $yiban['callback'],
                'station_url'    => (string) $yiban['station_url'],
                'school_id'      => (string) $yiban['school_id'],
                'enabled'        => (string) $yiban['app_id'] !== '' && (string) $yiban['app_secret'] !== '',
            ],
        ]);
    }

    public function save(): Response
    {
        CurrentAdmin::requireSchoolManager();

        $items = (array) request()->param('items', []);
        $service = new ConfigService();

        foreach ($items as $key => $value) {
            if (!in_array($key, self::EDITABLE, true)) {
                continue;
            }
            $service->set((string) $key, (string) $value);
        }

        // 易班凭据：留空表示「不修改」，避免后台一保存就把 Secret 清掉
        $yiban = (array) request()->param('yiban', []);
        foreach (['app_id', 'callback', 'station_url', 'school_id'] as $key) {
            if (array_key_exists($key, $yiban)) {
                $service->set($key, trim((string) $yiban[$key]));
            }
        }
        if (!empty($yiban['app_secret'])) {
            $service->set('app_secret', trim((string) $yiban['app_secret']));
        }

        return Api::ok(null, '已保存');
    }
}
