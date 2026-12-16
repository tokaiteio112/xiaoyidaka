<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\YbOrg;
use app\common\support\Api;
use think\Response;

/**
 * 组织机构（学院列表）
 *
 * 易班没有机构树接口，学院是学生登录时从校方认证里沉淀下来的，
 * 这里只做查询，供「打卡范围」「院级账号」「学院筛选」下拉使用。
 */
class Org
{
    public function colleges(): Response
    {
        $rows = YbOrg::where('status', 1)
            ->order('name', 'asc')
            ->field('yb_org_id, name')->select()->toArray();

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'org_id' => (string) $row['yb_org_id'],
                'name'   => (string) ($row['name'] ?: $row['yb_org_id']),
            ];
        }

        return Api::ok($list);
    }

    public function index(): Response
    {
        $rows = YbOrg::where('status', 1)->order('name', 'asc')->select()->toArray();
        return Api::ok(['list' => $rows]);
    }
}
