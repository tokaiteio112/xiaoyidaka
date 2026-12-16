<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\model\YbOrg;
use app\common\support\Api;
use think\Response;

/**
 * 学院列表（排行榜筛选用）
 *
 * 只暴露机构名称，不含任何学生信息；机构树为空时返回空数组，
 * 前端自动隐藏筛选框。
 */
class Org
{
    public function colleges(): Response
    {
        $rows = YbOrg::where('status', 1)
            ->order('name', 'asc')
            ->field('yb_org_id, name')
            ->select()->toArray();

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'org_id' => (string) $row['yb_org_id'],
                'name'   => (string) ($row['name'] ?: $row['yb_org_id']),
            ];
        }

        return Api::ok($list);
    }
}
