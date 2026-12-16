<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

use app\common\model\YbActiveLog;

/**
 * 活跃度「只记录、不上报」实现（优势 2 的当前状态）
 *
 * 现在就把用户行为沉淀到 yb_active_log，report_status 停在 0（待上报）。
 * 将来接通易班活跃度接口后：
 *   1. 换成 YibanActiveReporter
 *   2. 跑一次 flushPending() 即可补报历史数据
 */
class DbActiveReporter implements ActiveReporterInterface
{
    public function isEnabled(): bool
    {
        return true; // 记录能力已启用，只是不上报
    }

    public function report(int $userId, string $ybUserId, string $action, string $objectType = '', int $objectId = 0): bool
    {
        $key = sprintf('%d:%s:%s:%d:%s', $userId, $action, $objectType, $objectId, date('Y-m-d'));

        // 幂等：同一天同一对象同一行为只记一条
        if (YbActiveLog::where('idempotent_key', $key)->find()) {
            return false;
        }

        try {
            YbActiveLog::create([
                'user_id'        => $userId,
                'yb_user_id'     => $ybUserId,
                'action'         => $action,
                'object_type'    => $objectType,
                'object_id'      => $objectId,
                'idempotent_key' => $key,
                'report_status'  => 0,
            ]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function flushPending(int $limit = 500): int
    {
        // 尚未接通上报接口，直接返回 0
        return 0;
    }
}
