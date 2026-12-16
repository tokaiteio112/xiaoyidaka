<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\model\CheckinBanner;
use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinTaskSlot;
use app\common\model\CheckinView;
use app\common\model\User;
use app\common\service\CheckinService;
use app\common\service\ConfigService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentUser;
use think\Response;

/**
 * 打卡端任务（首页 / 详情 / 日历 / 规则）
 */
class Task
{
    /**
     * 首页：我的打卡任务 + 个人统计 + 宣传位
     *
     * 已启用、今天可参与的任务排在前面；已结束的也返回（灰掉），
     * 学生能看到自己参与过的历史任务。
     */
    public function index(): Response
    {
        $user = CurrentUser::require();
        $uid  = (int) $user->getKey();
        $today = date('Y-m-d');

        $this->recordView(0, $uid);

        $tasks = CheckinTask::where('status', CheckinTask::STATUS_ENABLED)
            ->order('sort', 'asc')->order('id', 'desc')
            ->select();

        $list = [];
        $todayDone = 0;
        $totalDone = 0;

        foreach ($tasks as $task) {
            if (!CheckinService::inScope($task, $user)) {
                continue;
            }

            $taskId  = (int) $task->getKey();
            $slots   = CheckinTaskSlot::ofTask($taskId);
            $checked = CheckinRecord::checkedSlotIds($taskId, $uid, $today);
            $todayTotal = count($slots);
            $todayCnt   = count($checked);
            $mine       = CheckinRecord::countOfUser($taskId, $uid);

            $todayDone += $todayCnt;
            $totalDone += $mine;

            $list[] = [
                'id'                => $taskId,
                'title'             => (string) $task->getData('title'),
                'cover'             => (string) $task->getData('cover'),
                'start_date'        => (string) $task->getData('start_date'),
                'end_date'          => (string) $task->getData('end_date'),
                'phase'             => $task->phase($today),
                'phase_text'        => $task->phaseText($today),
                'freq_type'         => (int) $task->getData('freq_type'),
                'weekdays'          => $task->getData('weekdays') ?: [],
                'is_checkin_day'    => $task->isCheckinDay($today),
                'participant_count' => (int) $task->getData('participant_count'),
                'today_done'        => $todayCnt,
                'today_total'       => $todayTotal,
                'my_total'          => $mine,
                'slot_names'        => array_map(static fn ($s) => (string) $s['name'], $slots),
                'limited_org'       => $task->scopeOrgIds() !== [],
            ];
        }

        // 进行中的排前面
        usort($list, static function ($a, $b) {
            $rank = ['ongoing' => 0, 'upcoming' => 1, 'ended' => 2];
            return ($rank[$a['phase']] <=> $rank[$b['phase']]) ?: ($a['id'] <=> $b['id']);
        });

        $banners = CheckinBanner::where('status', 1)
            ->order('sort', 'asc')->order('id', 'desc')
            ->field('id,title,subtitle,image,link_url')->select()->toArray();

        $weekdayText = ['', '星期一', '星期二', '星期三', '星期四', '星期五', '星期六', '星期日'];

        return Api::ok([
            'date'        => $today,
            'weekday'     => $weekdayText[(int) date('N')],
            'today_done'  => $todayDone,
            'total_done'  => $totalDone,
            'tasks'       => $list,
            'banners'     => $banners,
            'community_enabled' => (new ConfigService())->get('community_enabled', '1') === '1',
        ]);
    }

    /**
     * 任务详情：规则 + 今日时段状态
     */
    public function read(int $id): Response
    {
        $user = CurrentUser::require();
        $task = $this->mustFind($id);
        $uid  = (int) $user->getKey();
        $today = date('Y-m-d');

        $this->recordView($id, $uid);

        $mine = CheckinRecord::countOfUser($id, $uid);

        return Api::ok([
            'id'                => $id,
            'title'             => (string) $task->getData('title'),
            'cover'             => (string) $task->getData('cover'),
            'rule_text'         => (string) $task->getData('rule_text'),
            'start_date'        => (string) $task->getData('start_date'),
            'end_date'          => (string) $task->getData('end_date'),
            'phase'             => $task->phase($today),
            'phase_text'        => $task->phaseText($today),
            'freq_type'         => (int) $task->getData('freq_type'),
            'weekdays'          => $task->getData('weekdays') ?: [],
            'is_checkin_day'    => $task->isCheckinDay($today),
            'participant_count' => (int) $task->getData('participant_count'),
            'my_total'          => $mine,
            'slots'             => CheckinService::todaySlots($task, $uid, $today),
            'max_images'        => CheckinService::maxImages(),
            'content_required'  => CheckinService::contentRequired(),
            'community_enabled' => (new ConfigService())->get('community_enabled', '1') === '1',
            'can_checkin'       => $task->phase($today) === 'ongoing'
                && (int) $task->getData('status') === CheckinTask::STATUS_ENABLED
                && $task->isCheckinDay($today),
        ]);
    }

    /**
     * 打卡日历：某月每天我打了几次 / 应该打几次
     */
    public function calendar(int $id): Response
    {
        $user = CurrentUser::require();
        $task = $this->mustFind($id);

        $month = (string) request()->param('month', date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $first = $month . '-01';
        $last  = date('Y-m-t', strtotime($first));
        $uid   = (int) $user->getKey();

        $rows = CheckinRecord::where('task_id', $id)
            ->where('user_id', $uid)
            ->whereBetween('checkin_date', [$first, $last])
            ->field('checkin_date, COUNT(*) AS cnt')
            ->group('checkin_date')
            ->select()->toArray();

        $done = [];
        foreach ($rows as $row) {
            $done[(string) $row['checkin_date']] = (int) $row['cnt'];
        }

        $slotCount = count(CheckinTaskSlot::ofTask($id));
        $days = [];
        for ($d = 1; $d <= (int) date('t', strtotime($first)); $d++) {
            $date = $month . '-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
            $days[] = [
                'date'         => $date,
                'done'         => $done[$date] ?? 0,
                'total'        => $slotCount,
                'is_checkin_day' => $task->isCheckinDay($date),
            ];
        }

        return Api::ok([
            'month' => $month,
            'days'  => $days,
            'total_month_done' => array_sum($done),
        ]);
    }

    protected function mustFind(int $id): CheckinTask
    {
        $task = CheckinTask::findEnabled($id);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }
        return $task;
    }

    /** 访问量：每个用户每天同一任务只记一次，避免刷数 */
    protected function recordView(int $taskId, int $userId): void
    {
        try {
            $today = date('Y-m-d');
            $exists = CheckinView::where('task_id', $taskId)
                ->where('user_id', $userId)
                ->where('view_date', $today)
                ->find();
            if ($exists) {
                return;
            }
            CheckinView::create([
                'task_id'   => $taskId,
                'user_id'   => $userId,
                'ip'        => (string) request()->ip(),
                'view_date' => $today,
            ]);
        } catch (\Throwable $e) {
            // 访问统计失败不影响业务
        }
    }
}
