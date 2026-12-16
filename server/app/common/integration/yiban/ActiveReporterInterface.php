<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 易班活跃度上报能力抽象（优势 2 预留）
 */
interface ActiveReporterInterface
{
    /** 是否已接通真实上报通道 */
    public function isEnabled(): bool;

    /**
     * 记录一次行为；已接通时异步上报
     * @return bool 是否记录成功（重复行为返回 false）
     */
    public function report(int $userId, string $ybUserId, string $action, string $objectType = '', int $objectId = 0): bool;

    /** 补报历史待上报记录，返回成功条数 */
    public function flushPending(int $limit = 500): int;
}
