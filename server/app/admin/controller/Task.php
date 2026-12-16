<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\common\model\CheckinLike;
use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinTaskSlot;
use app\common\model\CheckinView;
use app\common\support\AdminScope;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentAdmin;
use think\facade\Db;
use think\Response;

/**
 * 打卡管理（后台核心列表 + 发布端共用）
 *
 * 两级发布：
 *   校级账号（org_id=''）→ 看得到全部任务；可以停用院级任务、可以删除任何任务
 *   院级账号（org_id≠''）→ 只看得到自己学院的任务；不能删除
 */
class Task
{
    /**
     * 列表
     *
     * GET /admin-api/tasks?keyword=&status=&page=&pageSize=
     */
    public function index(): Response
    {
        $keyword  = trim((string) request()->param('keyword', ''));
        $status   = request()->param('status', '');
        $page     = max(1, (int) request()->param('page', 1));
        $pageSize = min(100, max(1, (int) request()->param('pageSize', 15)));
        $from     = (string) request()->param('date_from', '');
        $to       = (string) request()->param('date_to', '');

        $scope = AdminScope::of();

        $query = CheckinTask::where('1=1');
        $scope->scopeTasks($query);

        if ($keyword !== '') {
            $query->whereLike('title', '%' . $keyword . '%');
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }
        if ($from !== '') {
            $query->where('end_date', '>=', $from);
        }
        if ($to !== '') {
            $query->where('start_date', '<=', $to);
        }

        $total = (clone $query)->count();
        $rows  = $query->order('sort', 'asc')->order('id', 'desc')
            ->page($page, $pageSize)->select();

        $taskIds = array_map(static fn ($t) => (int) $t->getKey(), iterator_to_array($rows));
        $slotMap = [];
        if ($taskIds !== []) {
            foreach (CheckinTaskSlot::whereIn('task_id', $taskIds)->order('sort', 'asc')->select() as $slot) {
                $slotMap[(int) $slot->getData('task_id')][] = [
                    'id'         => (int) $slot->getKey(),
                    'name'       => (string) $slot->getData('name'),
                    'start_time' => (string) $slot->getData('start_time'),
                    'end_time'   => (string) $slot->getData('end_time'),
                ];
            }
        }

        $today = date('Y-m-d');
        $list = [];
        foreach ($rows as $i => $task) {
            $id = (int) $task->getKey();
            $list[] = [
                'id'                => $id,
                'title'             => (string) $task->getData('title'),
                'cover'             => (string) $task->getData('cover'),
                'rule_text'         => (string) $task->getData('rule_text'),
                'start_date'        => (string) $task->getData('start_date'),
                'end_date'          => (string) $task->getData('end_date'),
                'freq_type'         => (int) $task->getData('freq_type'),
                'weekdays'          => $task->getData('weekdays') ?: [],
                'scope_org_ids'     => $task->scopeOrgIds(),
                'status'            => (int) $task->getData('status'),
                'phase'             => $task->phase($today),
                'phase_text'        => $task->phaseText($today),
                'sort'              => (int) $task->getData('sort'),
                'participant_count' => (int) $task->getData('participant_count'),
                'record_count'      => (int) $task->getData('record_count'),
                'owner_org_id'      => (string) $task->getData('owner_org_id'),
                'owner_org_name'    => (string) $task->getData('owner_org_name'),
                'slots'             => $slotMap[$id] ?? [],
                'can_edit'          => $scope->canEditTask($task),
                'can_toggle'        => $scope->canToggleTask($task),
                'can_delete'        => $scope->canDeleteTask($task),
                'created_at'        => (string) $task->getData('created_at'),
            ];
        }

        return Api::page($list, $total, $page, $pageSize);
    }

    public function read(int $id): Response
    {
        $scope = AdminScope::of();
        $task  = $this->mustFind($id);
        if (!$scope->canManageTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '该任务不属于你所在的学院');
        }

        $data = $task->toArray();
        $data['scope_org_ids'] = $task->scopeOrgIds();
        $data['weekdays']      = $task->getData('weekdays') ?: [];
        $data['phase']         = $task->phase();
        $data['phase_text']    = $task->phaseText();
        $data['slots']         = CheckinTaskSlot::ofTask($id);
        $data['can_edit']      = $scope->canEditTask($task);
        $data['can_delete']    = $scope->canDeleteTask($task);

        return Api::ok($data);
    }

    /**
     * 新建 / 编辑
     *
     * 归属单位不由前端传：校级账号建出来的是校级任务，
     * 院级账号建出来自动落自己学院，避免改 owner 越权。
     */
    public function save(): Response
    {
        $admin = CurrentAdmin::requireManager();
        $scope = AdminScope::of($admin);

        $id = (int) request()->param('id', 0);

        // 先判权限再校验字段，否则返回的字段错误会掩盖越权
        $task = $id > 0 ? $this->mustFind($id) : null;
        if ($task && !$scope->canEditTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '校级账号不能修改院级任务的内容');
        }

        $data = $this->validatedInput();

        Db::startTrans();
        try {
            if ($task) {
                $task->save($data);
                $taskId = $id;
                // 时段：先删后插，编辑表单看到的就是最终状态
                CheckinTaskSlot::where('task_id', $taskId)->delete();
            } else {
                $data['created_by']   = (int) $admin->getKey();
                $data['owner_org_id'] = $admin->orgId();
                $data['owner_org_name'] = $admin->orgId() !== ''
                    ? (string) $admin->getData('org_name')
                    : '';
                $task = CheckinTask::create($data);
                $taskId = (int) $task->getKey();
            }

            $slots = (array) request()->param('slots', []);
            foreach (array_values($slots) as $i => $slot) {
                $name = trim((string) ($slot['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                CheckinTaskSlot::create([
                    'task_id'    => $taskId,
                    'name'       => mb_substr($name, 0, 50),
                    'start_time' => $this->normalizeTime((string) ($slot['start_time'] ?? '00:00'), '00:00'),
                    'end_time'   => $this->normalizeTime((string) ($slot['end_time'] ?? '23:59'), '23:59'),
                    'sort'       => $i,
                ]);
            }

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        return Api::ok(['id' => $taskId], '已保存');
    }

    /**
     * 启用 / 停用（手机端「一键上下架」也走这里）
     */
    public function toggle(int $id): Response
    {
        $scope = AdminScope::of();
        $task  = $this->mustFind($id);
        if (!$scope->canToggleTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '只能启停自己学院的任务');
        }

        $status = (int) request()->param('status', $task->getData('status') ? 0 : 1);
        $task->save(['status' => $status ? 1 : 0]);

        return Api::ok(['status' => (int) $task->getData('status')], $status ? '已启用' : '已停用');
    }

    /**
     * 删除任务
     *
     * PRD：只有校级管理员有删除权限；删除时任务下的打卡记录、点赞一并删除，无法恢复。
     */
    public function delete(int $id): Response
    {
        CurrentAdmin::requireSchoolManager();
        $task = $this->mustFind($id);

        Db::startTrans();
        try {
            $recordIds = CheckinRecord::where('task_id', $id)->column('id');
            if ($recordIds !== []) {
                CheckinLike::whereIn('record_id', $recordIds)->delete();
            }
            CheckinRecord::where('task_id', $id)->delete();
            CheckinTaskSlot::where('task_id', $id)->delete();
            // 访问记录不删会留在「访问统计」里，显示成「任务 #5」这种孤儿行
            CheckinView::where('task_id', $id)->delete();
            CheckinTask::where('id', $id)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        return Api::ok(null, '已删除');
    }

    /**
     * 复制任务（克隆基本信息和时段，不带打卡记录）
     */
    public function copy(int $id): Response
    {
        $scope = AdminScope::of();
        $task  = $this->mustFind($id);
        if (!$scope->canManageTask($task)) {
            throw new ApiException(ApiCode::FORBIDDEN, '该任务不属于你所在的学院');
        }

        $admin = CurrentAdmin::requireManager();

        Db::startTrans();
        try {
            $new = CheckinTask::create([
                'title'        => mb_substr((string) $task->getData('title') . '（副本）', 0, 200),
                'rule_text'    => (string) $task->getData('rule_text'),
                'cover'        => (string) $task->getData('cover'),
                'start_date'   => (string) $task->getData('start_date'),
                'end_date'     => (string) $task->getData('end_date'),
                'freq_type'    => (int) $task->getData('freq_type'),
                'weekdays'     => $task->getData('weekdays') ?: [],
                'scope_org_ids' => $task->scopeOrgIds(),
                'status'       => CheckinTask::STATUS_DISABLED,
                'sort'         => (int) $task->getData('sort'),
                'created_by'   => (int) $admin->getKey(),
                'owner_org_id'   => $admin->orgId(),
                'owner_org_name' => $admin->orgId() !== '' ? (string) $admin->getData('org_name') : '',
            ]);
            $newId = (int) $new->getKey();

            foreach (CheckinTaskSlot::ofTask($id) as $slot) {
                CheckinTaskSlot::create([
                    'task_id'    => $newId,
                    'name'       => (string) $slot['name'],
                    'start_time' => (string) $slot['start_time'],
                    'end_time'   => (string) $slot['end_time'],
                    'sort'       => (int) $slot['sort'],
                ]);
            }

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        return Api::ok(['id' => $newId], '已复制，请在编辑页调整日期后启用');
    }

    /** 排序：批量传 [{id, sort}] */
    public function sort(): Response
    {
        $scope = AdminScope::of();
        $items = (array) request()->param('items', []);
        foreach ($items as $item) {
            $task = CheckinTask::find((int) ($item['id'] ?? 0));
            if ($task && $scope->canToggleTask($task)) {
                $task->save(['sort' => (int) ($item['sort'] ?? 0)]);
            }
        }
        return Api::ok(null, '已排序');
    }

    protected function validatedInput(): array
    {
        $title     = trim((string) request()->param('title', ''));
        $startDate = (string) request()->param('start_date', '');
        $endDate   = (string) request()->param('end_date', '');
        $freqType  = (int) request()->param('freq_type', CheckinTask::FREQ_DAILY);

        if ($title === '') {
            throw new ApiException(ApiCode::INVALID_PARAM, '请填写活动名称');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            throw new ApiException(ApiCode::INVALID_PARAM, '请选择开始和结束日期');
        }
        if ($startDate > $endDate) {
            throw new ApiException(ApiCode::INVALID_PARAM, '结束日期不能早于开始日期');
        }

        $weekdays = [];
        if ($freqType === CheckinTask::FREQ_WEEKDAYS) {
            $weekdays = array_values(array_unique(array_filter(
                array_map('intval', (array) request()->param('weekdays', [])),
                static fn ($d) => $d >= 1 && $d <= 7
            )));
            sort($weekdays);
            if ($weekdays === []) {
                throw new ApiException(ApiCode::INVALID_PARAM, '自定义周几至少要选一天');
            }
        } else {
            $freqType = CheckinTask::FREQ_DAILY;
        }

        $slots = (array) request()->param('slots', []);
        $validSlots = array_filter($slots, static fn ($s) => trim((string) ($s['name'] ?? '')) !== '');
        if ($validSlots === []) {
            throw new ApiException(ApiCode::INVALID_PARAM, '请至少添加一个打卡时段');
        }

        $scopeIds = array_values(array_unique(array_filter(
            array_map(static fn ($v) => trim((string) $v), (array) request()->param('scope_org_ids', [])),
            static fn ($v) => $v !== ''
        )));

        return [
            'title'         => mb_substr($title, 0, 200),
            'rule_text'     => (string) request()->param('rule_text', ''),
            'cover'         => (string) request()->param('cover', ''),
            'start_date'    => $startDate,
            'end_date'      => $endDate,
            'freq_type'     => $freqType,
            'weekdays'      => $freqType === CheckinTask::FREQ_WEEKDAYS ? $weekdays : [],
            'scope_org_ids' => $scopeIds,
            'status'        => (int) request()->param('status', CheckinTask::STATUS_ENABLED) ? 1 : 0,
            'sort'          => (int) request()->param('sort', 0),
        ];
    }

    protected function normalizeTime(string $value, string $default): string
    {
        if (!preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return $default;
        }
        return str_pad($value, 5, '0', STR_PAD_LEFT);
    }

    protected function mustFind(int $id): CheckinTask
    {
        $task = CheckinTask::find($id);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }
        return $task;
    }
}
