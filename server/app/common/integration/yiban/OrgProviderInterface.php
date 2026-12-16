<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 组织机构能力抽象（优势 1 预留）
 *
 * 数据来源计划为「校级接口」。当前只有 Null 实现，
 * 活动范围固定为全校，不影响投稿流程。
 */
interface OrgProviderInterface
{
    public function isAvailable(): bool;

    /**
     * 拉取机构树
     * @return array<int, array{org_id:string,parent_id:string,name:string,type:int,level:int,path:string,member_count:int}>
     */
    public function fetchTree(): array;

    /** 把机构树落到 yb_org 表，返回写入条数 */
    public function sync(): int;

    /** 判断用户所属机构是否落在允许范围内 */
    public function inScope(string $userOrgId, array $scopeOrgIds): bool;
}
