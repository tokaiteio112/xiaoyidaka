<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\Admin;
use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\User;
use app\common\support\AdminScope;
use app\common\support\Api;
use think\facade\Db;
use think\Response;

/**
 * 后台概览
 */
class Dashboard
{
    public function index(): Response
    {
        $scope = AdminScope::of();
        $ids   = $scope->taskIdsInScope();
        $today = date('Y-m-d');

        $taskQuery = CheckinTask::where('1=1');
        $scope->scopeTasks($taskQuery);
        $taskTotal = (clone $taskQuery)->count();
        $taskActive = (clone $taskQuery)->where('status', CheckinTask::STATUS_ENABLED)
            ->where('end_date', '>=', $today)->count();

        $recordQuery = CheckinRecord::where('1=1');
        if ($ids !== null) {
            if ($ids === []) {
                $recordQuery->where('id', '<', 0);
            } else {
                $recordQuery->whereIn('task_id', $ids);
            }
        }

        $recordTotal = (clone $recordQuery)->count();
        $todayTotal  = (clone $recordQuery)->where('checkin_date', $today)->count();
        $userTotal   = (int) (clone $recordQuery)->count('DISTINCT user_id');

        // 近 7 天打卡趋势
        $from = date('Y-m-d', strtotime('-6 days'));
        $trendRows = (clone $recordQuery)->where('checkin_date', '>=', $from)
            ->field('checkin_date, COUNT(*) AS cnt')
            ->group('checkin_date')
            ->select()->toArray();

        $map = [];
        foreach ($trendRows as $row) {
            $map[(string) $row['checkin_date']] = (int) $row['cnt'];
        }

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $trend[] = ['date' => $date, 'count' => $map[$date] ?? 0];
        }

        // 最近打卡
        $latest = (clone $recordQuery)->order('id', 'desc')->limit(6)->select();
        $recent = [];
        if (!$latest->isEmpty()) {
            $uids  = array_map(static fn ($r) => (int) $r->getData('user_id'), iterator_to_array($latest));
            $users = User::whereIn('id', $uids)->column('real_name,nickname,avatar,college', 'id');
            $tids  = array_unique(array_map(static fn ($r) => (int) $r->getData('task_id'), iterator_to_array($latest)));
            $titles = CheckinTask::whereIn('id', $tids)->column('title', 'id');

            foreach ($latest as $record) {
                $uid = (int) $record->getData('user_id');
                $u   = $users[$uid] ?? [];
                $recent[] = [
                    'id'         => (int) $record->getKey(),
                    'task_title' => (string) ($titles[(int) $record->getData('task_id')] ?? ''),
                    'real_name'  => (string) ($u['real_name'] ?: ($u['nickname'] ?? '')),
                    'college'    => (string) ($u['college'] ?? ''),
                    'avatar'     => (string) ($u['avatar'] ?? ''),
                    'created_at' => (string) $record->getData('created_at'),
                ];
            }
        }

        return Api::ok([
            'task_total'  => $taskTotal,
            'task_active' => $taskActive,
            'record_total' => $recordTotal,
            'today_total' => $todayTotal,
            'user_total'  => $userTotal,
            'trend'       => $trend,
            'recent'      => $recent,
            'admin_total' => $scope->isSchoolLevel() ? Admin::count() : Admin::where('org_id', $scope->orgId())->count(),
        ]);
    }
}
