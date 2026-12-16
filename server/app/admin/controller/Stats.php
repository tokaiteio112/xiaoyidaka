<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinView;
use app\common\model\User;
use app\common\support\AdminScope;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\facade\Db;
use think\Response;

/**
 * 打卡统计 / 点赞统计 / 访问量统计
 */
class Stats
{
    /**
     * 打卡统计：按任务汇总 + 打卡排行榜
     *
     * GET /admin-api/stats/checkin?task_id=&org_id=
     */
    public function checkin(): Response
    {
        $scope  = AdminScope::of();
        $taskId = (int) request()->param('task_id', 0);
        $org    = trim((string) request()->param('org_id', ''));

        $task = $this->taskInScope($taskId, $scope);

        // 总体
        $base = CheckinRecord::where('task_id', $taskId);
        $recordCount = (clone $base)->count();
        $userCount   = (int) Db::name('checkin_records')->where('task_id', $taskId)->count('DISTINCT user_id');

        // 按学院汇总
        $byCollege = Db::name('checkin_records')->alias('r')
            ->join('users u', 'u.id = r.user_id', 'LEFT')
            ->where('r.task_id', $taskId)
            ->field('u.college, COUNT(*) AS records, COUNT(DISTINCT r.user_id) AS users')
            ->group('u.college')
            ->order('records', 'desc')
            ->select()->toArray();

        // 排行榜
        $ranking = $this->checkinRanking($taskId, $org);

        return Api::ok([
            'task' => [
                'id'    => $taskId,
                'title' => (string) $task->getData('title'),
            ],
            'summary' => [
                'participant_count' => $userCount,
                'record_count'      => (int) $recordCount,
            ],
            'by_college' => array_map(static fn ($r) => [
                'college' => (string) ($r['college'] ?: '（未填写学院）'),
                'users'   => (int) $r['users'],
                'records' => (int) $r['records'],
            ], $byCollege),
            'ranking' => $ranking,
        ]);
    }

    /** 打卡排行榜导出 */
    public function checkinExport(): Response
    {
        $scope  = AdminScope::of();
        $taskId = (int) request()->param('task_id', 0);
        $task   = $this->taskInScope($taskId, $scope);

        $rows = $this->checkinRanking($taskId, trim((string) request()->param('org_id', '')));

        $header = ['名次', '姓名', '学号', '学院', '班级', '打卡次数'];
        $csv = "\xEF\xBB\xBF" . implode(',', $header) . "\n";
        foreach ($rows as $row) {
            $csv .= implode(',', [
                $row['rank'], $this->csvCell($row['real_name']), $this->csvCell($row['student_no']),
                $this->csvCell($row['college']), $this->csvCell($row['class_name']), $row['score'],
            ]) . "\n";
        }

        return $this->csvResponse($csv, '打卡排行榜_' . $task->getData('title') . '_' . date('Ymd') . '.csv');
    }

    /**
     * 点赞统计：按任务汇总 + 点赞排行榜
     *
     * GET /admin-api/stats/like?task_id=
     */
    public function like(): Response
    {
        $scope  = AdminScope::of();
        $taskId = (int) request()->param('task_id', 0);
        $task   = $this->taskInScope($taskId, $scope);

        $likeCount = (int) Db::name('checkin_likes')->where('task_id', $taskId)->count();
        $likerCount = (int) Db::name('checkin_likes')->where('task_id', $taskId)->count('DISTINCT user_id');
        $ranking = $this->likeRanking($taskId, trim((string) request()->param('org_id', '')));

        return Api::ok([
            'task' => ['id' => $taskId, 'title' => (string) $task->getData('title')],
            'summary' => [
                'like_count'  => $likeCount,
                'liker_count' => $likerCount,
            ],
            'ranking' => $ranking,
        ]);
    }

    /** 点赞排行榜导出 */
    public function likeExport(): Response
    {
        $scope  = AdminScope::of();
        $taskId = (int) request()->param('task_id', 0);
        $task   = $this->taskInScope($taskId, $scope);

        $rows = $this->likeRanking($taskId, trim((string) request()->param('org_id', '')));

        $header = ['名次', '姓名', '学号', '学院', '班级', '获赞次数'];
        $csv = "\xEF\xBB\xBF" . implode(',', $header) . "\n";
        foreach ($rows as $row) {
            $csv .= implode(',', [
                $row['rank'], $this->csvCell($row['real_name']), $this->csvCell($row['student_no']),
                $this->csvCell($row['college']), $this->csvCell($row['class_name']), $row['score'],
            ]) . "\n";
        }

        return $this->csvResponse($csv, '点赞排行榜_' . $task->getData('title') . '_' . date('Ymd') . '.csv');
    }

    /**
     * 访问量统计：整体 PV/UV + 单任务 + 近 7 天趋势
     *
     * GET /admin-api/stats/views
     */
    public function views(): Response
    {
        $scope = AdminScope::of();
        $ids   = $scope->taskIdsInScope();

        $query = CheckinView::where('1=1');
        if ($ids !== null) {
            if ($ids === []) {
                $query->where('id', '<', 0);
            } else {
                $query->whereIn('task_id', $ids);
            }
        }

        $pv = (clone $query)->count();
        $uv = (int) (clone $query)->count('DISTINCT user_id');

        // 近 7 天趋势
        $from = date('Y-m-d', strtotime('-6 days'));
        $trendRows = (clone $query)->where('view_date', '>=', $from)
            ->field('view_date, COUNT(*) AS pv, COUNT(DISTINCT user_id) AS uv')
            ->group('view_date')
            ->select()->toArray();

        $byDate = [];
        foreach ($trendRows as $row) {
            $byDate[(string) $row['view_date']] = [
                'pv' => (int) $row['pv'],
                'uv' => (int) $row['uv'],
            ];
        }

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $trend[] = [
                'date' => $date,
                'pv'   => $byDate[$date]['pv'] ?? 0,
                'uv'   => $byDate[$date]['uv'] ?? 0,
            ];
        }

        // 单任务访问量 TOP
        $taskQuery = CheckinView::where('task_id', '>', 0);
        if ($ids !== null) {
            if ($ids === []) {
                $taskQuery->where('id', '<', 0);
            } else {
                $taskQuery->whereIn('task_id', $ids);
            }
        }
        $taskRows = $taskQuery->field('task_id, COUNT(*) AS pv, COUNT(DISTINCT user_id) AS uv')
            ->group('task_id')
            ->order('pv', 'desc')
            ->limit(20)
            ->select()->toArray();

        $taskIds   = array_map(static fn ($r) => (int) $r['task_id'], $taskRows);
        $titles    = $taskIds ? CheckinTask::whereIn('id', $taskIds)->column('title', 'id') : [];

        $byTask = [];
        foreach ($taskRows as $row) {
            $id = (int) $row['task_id'];
            $byTask[] = [
                'task_id' => $id,
                'title'   => (string) ($titles[$id] ?? ('任务 #' . $id)),
                'pv'      => (int) $row['pv'],
                'uv'      => (int) $row['uv'],
            ];
        }

        return Api::ok([
            'summary' => ['pv' => (int) $pv, 'uv' => $uv],
            'trend'   => $trend,
            'by_task' => $byTask,
        ]);
    }

    protected function checkinRanking(int $taskId, string $org): array
    {
        $query = Db::name('checkin_records')
            ->where('task_id', $taskId)
            ->field('user_id, COUNT(*) AS score')
            ->group('user_id');

        $rows = $this->applyOrg($query, $org)
            ->order('score', 'desc')->limit(200)->select()->toArray();

        return $this->withUsers($rows);
    }

    protected function likeRanking(int $taskId, string $org): array
    {
        $query = Db::name('checkin_likes')
            ->alias('l')
            ->join('checkin_records r', 'r.id = l.record_id')
            ->where('l.task_id', $taskId)
            ->field('l.user_id, COUNT(*) AS score')
            ->group('l.user_id');

        $rows = $this->applyOrg($query, $org, 'l.user_id')
            ->order('score', 'desc')->limit(200)->select()->toArray();

        return $this->withUsers($rows);
    }

    protected function applyOrg($query, string $org, string $userField = 'user_id')
    {
        if ($org !== '') {
            $uids = Db::name('users')->where('yb_org_id', $org)->column('id');
            if ($uids === []) {
                // 该学院还没有学生，返回空结果而不是放开范围
                $query->where($userField, '<', 0);
            } else {
                $query->whereIn($userField, $uids);
            }
        }
        return $query;
    }

    protected function withUsers(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $userIds = array_map(static fn ($r) => (int) $r['user_id'], $rows);
        $users = User::whereIn('id', $userIds)
            ->column('real_name,nickname,student_no,college,class_name,avatar', 'id');

        $list = [];
        foreach ($rows as $i => $row) {
            $uid = (int) $row['user_id'];
            $u   = $users[$uid] ?? null;
            if (!$u) {
                continue;
            }
            $list[] = [
                'rank'       => count($list) + 1,
                'user_id'    => $uid,
                'real_name'  => (string) ($u['real_name'] ?: $u['nickname']),
                'student_no' => (string) $u['student_no'],
                'college'    => (string) $u['college'],
                'class_name' => (string) $u['class_name'],
                'avatar'     => (string) $u['avatar'],
                'score'      => (int) $row['score'],
            ];
        }

        return $list;
    }

    protected function taskInScope(int $taskId, AdminScope $scope): CheckinTask
    {
        $task = CheckinTask::find($taskId);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }
        if (!$scope->canManageTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '该任务不属于你所在的学院');
        }
        return $task;
    }

    protected function csvCell($value): string
    {
        $value = (string) $value;
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    protected function csvResponse(string $csv, string $filename): Response
    {
        return response($csv)->header([
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="export.csv"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'Cache-Control'       => 'no-store',
        ]);
    }
}
