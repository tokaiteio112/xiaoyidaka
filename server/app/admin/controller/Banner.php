<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\CheckinBanner;
use app\common\service\ConfigService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use think\Response;

/**
 * 宣传位管理（校级）
 */
class Banner
{
    public function index(): Response
    {
        $rows = CheckinBanner::order('sort', 'asc')->order('id', 'asc')->select()->toArray();
        return Api::ok(['list' => $rows]);
    }

    public function save(): Response
    {
        CurrentAdmin::requireSchoolManager();

        $title = trim((string) request()->param('title', ''));
        if ($title === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '请填写标语');
        }

        $banner = CheckinBanner::create([
            'title'    => mb_substr($title, 0, 100),
            'subtitle' => mb_substr((string) request()->param('subtitle', ''), 0, 200),
            'image'    => (string) request()->param('image', ''),
            'link_url' => (string) request()->param('link_url', ''),
            'sort'     => (int) request()->param('sort', 0),
            'status'   => (int) request()->param('status', 1) ? 1 : 0,
        ]);

        return Api::ok(['id' => (int) $banner->getKey()], '已保存');
    }

    public function update(int $id): Response
    {
        CurrentAdmin::requireSchoolManager();

        $banner = CheckinBanner::find($id);
        if (!$banner) {
            throw new ApiException(ApiCode::NOT_FOUND, '宣传位不存在');
        }

        $payload = [];
        foreach (['title', 'subtitle', 'image', 'link_url'] as $field) {
            if (request()->has($field)) {
                $payload[$field] = (string) request()->param($field, '');
            }
        }
        if (request()->has('sort')) {
            $payload['sort'] = (int) request()->param('sort', 0);
        }
        if (request()->has('status')) {
            $payload['status'] = (int) request()->param('status', 1) ? 1 : 0;
        }

        if (isset($payload['title']) && trim($payload['title']) === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '请填写标语');
        }

        $banner->save($payload);
        return Api::ok(null, '已保存');
    }

    public function delete(int $id): Response
    {
        CurrentAdmin::requireSchoolManager();

        $banner = CheckinBanner::find($id);
        if (!$banner) {
            throw new ApiException(ApiCode::NOT_FOUND, '宣传位不存在');
        }
        $banner->delete();

        return Api::ok(null, '已删除');
    }
}
