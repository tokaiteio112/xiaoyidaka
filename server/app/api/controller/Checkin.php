<?php
declare(strict_types=1);

namespace app\api\controller;

use app\common\model\CheckinLike;
use app\common\model\CheckinRecord;
use app\common\model\CheckinTask;
use app\common\model\CheckinTaskSlot;
use app\common\model\User;
use app\common\service\CheckinService;
use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use app\common\support\CurrentUser;
use think\facade\Db;
use think\Response;

/**
 * 打卡提交 / 社区 / 双排行榜
 */
class Checkin
{
    /**
     * 提交打卡
     *
     * POST /api/checkin
     * { task_id, slot_id, content, images: [] }
     */
    public function submit(): Response
    {
        $user = CurrentUser::require();
        $taskId = (int) request()->param('task_id', 0);

        $task = CheckinTask::findEnabled($taskId);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }

        $data = CheckinService::submit($task, $user, [
            'slot_id' => (int) request()->param('slot_id', 0),
            'content' => (string) request()->param('content', ''),
            'images'  => (array) request()->param('images', []),
        ]);

        return Api::ok($data, '打卡成功');
    }

    /**
     * 今日各时段状态（打卡弹层用）
     */
    public function slots(int $id): Response
    {
        $user = CurrentUser::require();
        $task = CheckinTask::findEnabled($id);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }

        return Api::ok(CheckinService::todaySlots($task, (int) $user->getKey()));
    }

    /**
     * 打卡社区：按时间倒序
     */
    public function community(int $id): Response
    {
        $user = CurrentUser::require();
        if (!$this->communityEnabled()) {
            throw new ApiException(ApiCode::FORBIDDEN, '打卡社区暂未开放');
        }

        $task = CheckinTask::find($id);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }

        $page     = max(1, (int) request()->param('page', 1));
        $pageSize = min(50, max(1, (int) request()->param('pageSize', 10)));

        $query = CheckinRecord::where('task_id', $id);
        $total = (clone $query)->count();
        $rows  = $query->order('id', 'desc')->page($page, $pageSize)->select();

        // 一次取齐用户和点赞状态，别在循环里查库
        $userIds = array_unique(array_map(static fn ($r) => (int) $r->getData('user_id'), iterator_to_array($rows)));
        $users   = $userIds ? User::whereIn('id', $userIds)->column('real_name,nickname,avatar,gender,college,class_name', 'id') : [];

        $recordIds = array_map(static fn ($r) => (int) $r->getKey(), iterator_to_array($rows));
        $likedIds  = $recordIds
            ? array_map('intval', CheckinLike::whereIn('record_id', $recordIds)
                ->where('user_id', (int) $user->getKey())->column('record_id'))
            : [];

        $slotNames = [];
        foreach (CheckinTaskSlot::ofTask($id) as $slot) {
            $slotNames[(int) $slot['id']] = (string) $slot['name'];
        }

        $list = [];
        foreach ($rows as $record) {
            $item = CheckinService::recordPayload($record);
            $uid  = (int) $record->getData('user_id');

            if (isset($users[$uid])) {
                $u = $users[$uid];
                $item['user'] = [
                    'id'         => $uid,
                    'real_name'  => (string) ($u['real_name'] ?: $u['nickname']),
                    'nickname'   => (string) $u['nickname'],
                    'avatar'     => (string) $u['avatar'],
                    'gender'     => (int) $u['gender'],
                    'college'    => (string) $u['college'],
                    'class_name' => (string) $u['class_name'],
                ];
            }

            // 该用户在这个任务的累计打卡次数（社区里每条都要显示）
            $item['user_total'] = CheckinRecord::countOfUser($id, $uid);
            $item['slot_name']  = $slotNames[(int) $record->getData('slot_id')] ?? '';
            $item['liked']      = in_array((int) $record->getKey(), $likedIds, true);

            $list[] = $item;
        }

        return Api::page($list, $total, $page, $pageSize);
    }

    /**
     * 打卡排行榜：按累计打卡次数降序
     */
    public function ranking(int $id): Response
    {
        if (!$this->communityEnabled()) {
            throw new ApiException(ApiCode::FORBIDDEN, '排行榜暂未开放');
        }

        $params = request()->param();
        $org    = trim((string) ($params['org_id'] ?? ''));

        $rows = $this->rankingRows($id, 'check', $org);

        return Api::ok($this->withRank($rows));
    }

    /**
     * 点赞排行榜：按累计获赞数降序
     */
    public function likeRanking(int $id): Response
    {
        if (!$this->communityEnabled()) {
            throw new ApiException(ApiCode::FORBIDDEN, '排行榜暂未开放');
        }

        $params = request()->param();
        $org    = trim((string) ($params['org_id'] ?? ''));

        $rows = $this->rankingRows($id, 'like', $org);

        return Api::ok($this->withRank($rows));
    }

    /**
     * 点赞 / 取消点赞
     *
     * POST /api/records/:id/like  { action: like|unlike }
     */
    public function like(int $id): Response
    {
        $user = CurrentUser::require();
        $uid  = (int) $user->getKey();

        $record = CheckinRecord::find($id);
        if (!$record) {
            throw new ApiException(ApiCode::NOT_FOUND, '打卡记录不存在');
        }

        $action = (string) request()->param('action', 'like');

        if ($action === 'unlike') {
            $removed = CheckinLike::where('record_id', $id)->where('user_id', $uid)->delete();
            if ($removed) {
                Db::name('checkin_records')->where('id', $id)->where('like_count', '>', 0)
                    ->update(['like_count' => Db::raw('like_count - 1')]);
            }
            $record = CheckinRecord::find($id);
            return Api::ok(['liked' => false, 'like_count' => (int) $record->getData('like_count')]);
        }

        $exists = CheckinLike::where('record_id', $id)->where('user_id', $uid)->find();
        if (!$exists) {
            // 唯一索引兜底并发重复点赞
            try {
                CheckinLike::create([
                    'record_id' => $id,
                    'task_id'   => (int) $record->getData('task_id'),
                    'user_id'   => $uid,
                ]);
                Db::name('checkin_records')->where('id', $id)->inc('like_count')->update();
            } catch (\Throwable $e) {
                // 已经点过，忽略
            }
        }

        $record = CheckinRecord::find($id);
        return Api::ok(['liked' => true, 'like_count' => (int) $record->getData('like_count')]);
    }

    /**
     * 排行榜公共查询
     *
     * @param string $type check=打卡次数 like=获赞次数
     */
    protected function rankingRows(int $taskId, string $type, string $org): array
    {
        $task = CheckinTask::find($taskId);
        if (!$task) {
            throw new ApiException(ApiCode::TASK_NOT_FOUND);
        }

        if ($type === 'like') {
            // 获赞 = 该用户在这个任务下所有打卡记录被赞的总数
            $query = Db::name('checkin_likes')
                ->alias('l')
                ->join('checkin_records r', 'r.id = l.record_id')
                ->where('l.task_id', $taskId)
                ->field('l.user_id, COUNT(*) AS score')
                ->group('l.user_id');
        } else {
            $query = Db::name('checkin_records')
                ->where('task_id', $taskId)
                ->field('user_id, COUNT(*) AS score')
                ->group('user_id');
        }

        if ($org !== '') {
            $uids = Db::name('users')->where('yb_org_id', $org)->column('id');
            if ($uids === []) {
                return [];
            }
            // 点赞统计里 l 和 r 都有 user_id，必须写全前缀
            $query->whereIn($type === 'like' ? 'l.user_id' : 'user_id', $uids);
        }

        $rows = $query->order('score', 'desc')->limit(100)->select()->toArray();
        if ($rows === []) {
            return [];
        }

        $userIds = array_map(static fn ($r) => (int) $r['user_id'], $rows);
        $users   = User::whereIn('id', $userIds)->column('real_name,nickname,avatar,gender,college,class_name', 'id');

        $list = [];
        foreach ($rows as $row) {
            $uid = (int) $row['user_id'];
            $u   = $users[$uid] ?? null;
            if (!$u) {
                continue;
            }
            $list[] = [
                'user_id'    => $uid,
                'score'      => (int) $row['score'],
                'real_name'  => (string) ($u['real_name'] ?: $u['nickname']),
                'avatar'     => (string) $u['avatar'],
                'gender'     => (int) $u['gender'],
                'college'    => (string) $u['college'],
                'class_name' => (string) $u['class_name'],
            ];
        }
        return $list;
    }

    protected function withRank(array $rows): array
    {
        foreach ($rows as $i => &$row) {
            $row['rank'] = $i + 1;
        }
        return $rows;
    }

    protected function communityEnabled(): bool
    {
        return (new \app\common\service\ConfigService())->get('community_enabled', '1') === '1';
    }
}
