<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinTaskSlot;
use app\common\model\User;
use app\common\support\AdminScope;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\Response;

/**
 * 打卡记录
 */
class Record
{
    /**
     * 列表
     *
     * GET /admin-api/records?task_id=&keyword=&college=&date_from=&date_to=
     */
    public function index(): Response
    {
        $this->applyScope();

        $taskId   = (int) request()->param('task_id', 0);
        $keyword  = trim((string) request()->param('keyword', ''));
        $college  = trim((string) request()->param('college', ''));
        $dateFrom = (string) request()->param('date_from', '');
        $dateTo   = (string) request()->param('date_to', '');
        $page     = max(1, (int) request()->param('page', 1));
        $pageSize = min(100, max(1, (int) request()->param('pageSize', 15)));

        [$query, $total] = $this->buildQuery($taskId, $keyword, $college, $dateFrom, $dateTo, $page, $pageSize);

        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select();
        $list = $this->decorate(iterator_to_array($rows));

        return Api::page($list, $total, $page, $pageSize);
    }

    /**
     * 导出 CSV（Excel 可直接打开）
     *
     * GET /admin-api/records/export?task_id=&...
     */
    public function export(): Response
    {
        $this->applyScope();

        $taskId   = (int) request()->param('task_id', 0);
        $keyword  = trim((string) request()->param('keyword', ''));
        $college  = trim((string) request()->param('college', ''));
        $dateFrom = (string) request()->param('date_from', '');
        $dateTo   = (string) request()->param('date_to', '');

        [$query] = $this->buildQuery($taskId, $keyword, $college, $dateFrom, $dateTo, 1, 0);
        $rows = $query->order('id', 'asc')->limit(20000)->select();
        $list = $this->decorate(iterator_to_array($rows));

        $header = ['记录ID', '任务', '姓名', '学号', '学院', '班级', '时段', '打卡日期', '打卡内容', '图片', '获赞', '提交时间'];
        $csv = "\xEF\xBB\xBF" . implode(',', array_map([$this, 'csvCell'], $header)) . "\n";

        foreach ($list as $row) {
            $line = [
                $row['id'],
                $row['task_title'],
                $row['real_name'],
                $row['student_no'],
                $row['college'],
                $row['class_name'],
                $row['slot_name'],
                $row['checkin_date'],
                $row['content'],
                implode(' ', $row['images']),
                $row['like_count'],
                $row['created_at'],
            ];
            $csv .= implode(',', array_map([$this, 'csvCell'], $line)) . "\n";
        }

        $filename = '打卡记录_' . date('Ymd_His') . '.csv';
        return response($csv)->header([
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="export.csv"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'Cache-Control'       => 'no-store',
        ]);
    }

    /**
     * 单条记录详情（含图片，后台审核用）
     */
    public function read(int $id): Response
    {
        $this->applyScope();

        $record = CheckinRecord::find($id);
        if (!$record) {
            throw new ApiException(ApiCode::NOT_FOUND, '打卡记录不存在');
        }
        $task = CheckinTask::find((int) $record->getData('task_id'));
        if (!$task || !AdminScope::of()->canManageTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '该记录不属于你所在学院的打卡任务');
        }

        $list = $this->decorate([$record]);
        return Api::ok($list[0]);
    }

    /**
     * 删除单条违规记录（校级管理员）
     */
    public function delete(int $id): Response
    {
        \app\common\support\CurrentAdmin::requireSchoolManager();

        $record = CheckinRecord::find($id);
        if (!$record) {
            throw new ApiException(ApiCode::NOT_FOUND, '打卡记录不存在');
        }

        $taskId = (int) $record->getData('task_id');
        $userId = (int) $record->getData('user_id');

        $record->delete();

        // 冗余计数重算
        $task = CheckinTask::find($taskId);
        if ($task) {
            $task->save([
                'record_count'      => (int) CheckinRecord::where('task_id', $taskId)->count(),
                'participant_count' => (int) \think\facade\Db::name('checkin_records')
                    ->where('task_id', $taskId)->count('DISTINCT user_id'),
            ]);
        }

        return Api::ok(null, '已删除');
    }

    /**
     * 范围 + 公共筛选
     *
     * @return array{0:\think\db\Query,1:int}
     */
    protected function buildQuery(int $taskId, string $keyword, string $college, string $dateFrom, string $dateTo, int $page, int $pageSize): array
    {
        $scope = AdminScope::of();
        $ids   = $scope->taskIdsInScope();

        $query = CheckinRecord::alias('r')
            ->join('users u', 'u.id = r.user_id', 'LEFT')
            ->field('r.*')
            ->where('1=1');

        if ($ids !== null) {
            if ($ids === []) {
                $query->where('r.id', '<', 0);
            } else {
                $query->whereIn('r.task_id', $ids);
            }
        }

        if ($taskId > 0) {
            $query->where('r.task_id', $taskId);
        }
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->whereLike('u.real_name', '%' . $keyword . '%')
                    ->whereOr('u.nickname', 'like', '%' . $keyword . '%')
                    ->whereOr('u.student_no', 'like', '%' . $keyword . '%');
            });
        }
        if ($college !== '') {
            $query->where('u.college', $college);
        }
        if ($dateFrom !== '') {
            $query->where('r.checkin_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->where('r.checkin_date', '<=', $dateTo);
        }

        $total = $pageSize > 0 ? (clone $query)->count() : 0;

        return [$query, $total];
    }

    protected function applyScope(): void
    {
        AdminScope::of();
    }

    /**
     * 补上任务名、时段名、用户资料、图片完整地址
     */
    protected function decorate(array $records): array
    {
        if ($records === []) {
            return [];
        }

        $taskIds = array_unique(array_map(static fn ($r) => (int) $r->getData('task_id'), $records));
        $tasks   = CheckinTask::whereIn('id', $taskIds)->column('title', 'id');

        $slotIds = array_unique(array_map(static fn ($r) => (int) $r->getData('slot_id'), $records));
        $slots   = $slotIds
            ? CheckinTaskSlot::whereIn('id', $slotIds)->column('name', 'id')
            : [];

        $userIds = array_unique(array_map(static fn ($r) => (int) $r->getData('user_id'), $records));
        $users   = User::whereIn('id', $userIds)
            ->column('real_name,nickname,student_no,college,class_name,avatar', 'id');

        $list = [];
        foreach ($records as $record) {
            $uid = (int) $record->getData('user_id');
            $u   = $users[$uid] ?? [];

            $images = $record->getData('images');
            $images = is_array($images)
                ? array_map(static fn ($p) => '/' . ltrim((string) $p, '/'), $images)
                : [];

            $list[] = [
                'id'           => (int) $record->getKey(),
                'task_id'      => (int) $record->getData('task_id'),
                'task_title'   => (string) ($tasks[(int) $record->getData('task_id')] ?? ''),
                'slot_name'    => (string) ($slots[(int) $record->getData('slot_id')] ?? ''),
                'user_id'      => $uid,
                'real_name'    => (string) ($u['real_name'] ?: ($u['nickname'] ?? '')),
                'student_no'   => (string) ($u['student_no'] ?? ''),
                'college'      => (string) ($u['college'] ?? ''),
                'class_name'   => (string) ($u['class_name'] ?? ''),
                'avatar'       => (string) ($u['avatar'] ?? ''),
                'checkin_date' => (string) $record->getData('checkin_date'),
                'content'      => (string) $record->getData('content'),
                'images'       => $images,
                'like_count'   => (int) $record->getData('like_count'),
                'created_at'   => (string) $record->getData('created_at'),
            ];
        }

        return $list;
    }

    protected function csvCell($value): string
    {
        $value = (string) $value;
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
