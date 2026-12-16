<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

use app\common\model\YbOrg;

/**
 * 组织机构桩实现
 *
 * - isAvailable() 恒为 false，后台同步按钮会提示未接入
 * - inScope() 在数据为空时退化为「全校可投」，保证活动可正常使用
 */
class NullOrgProvider implements OrgProviderInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function fetchTree(): array
    {
        return [];
    }

    public function sync(): int
    {
        return 0;
    }

    public function inScope(string $userOrgId, array $scopeOrgIds): bool
    {
        if (empty($scopeOrgIds)) {
            return true; // 未设置范围 = 全校
        }

        if ($userOrgId === '') {
            return false;
        }

        // 已同步过机构树时，按物化路径做前缀匹配
        $userOrg = YbOrg::where('yb_org_id', $userOrgId)->find();
        if (!$userOrg) {
            return false;
        }

        $scopeOrgs = YbOrg::whereIn('yb_org_id', $scopeOrgIds)->select();
        $userPath  = (string) $userOrg->getData('path');

        foreach ($scopeOrgs as $scope) {
            $scopePath = (string) $scope->getData('path');
            if ($scopePath !== '' && str_starts_with($userPath, $scopePath)) {
                return true;
            }
        }

        return false;
    }
}
