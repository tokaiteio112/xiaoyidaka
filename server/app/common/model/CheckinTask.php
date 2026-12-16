<?php
declare(strict_types=1);

namespace app\common\model;

class CheckinTask extends BaseModel
{
    protected $name = 'checkin_tasks';

    protected $json = ['weekdays', 'scope_org_ids'];

    protected $jsonAssoc = true;

    public const STATUS_DISABLED = 0;
    public const STATUS_ENABLED  = 1;

    public const FREQ_DAILY    = 1;
    public const FREQ_WEEKDAYS = 2;

    public static function findEnabled(int $id): ?self
    {
        return self::where('id', $id)->where('status', self::STATUS_ENABLED)->find();
    }

    /** 任务是否已开始（未结束另判） */
    public function hasStarted(?string $date = null): bool
    {
        $today = $date ?: date('Y-m-d');
        return $today >= (string) $this->getData('start_date');
    }

    public function hasEnded(?string $date = null): bool
    {
        $today = $date ?: date('Y-m-d');
        return $today > (string) $this->getData('end_date');
    }

    /**
     * 今天是不是打卡日
     *
     * 每天打卡：都算；自定义周几：看 weekdays 里有没有今天。
     */
    public function isCheckinDay(?string $date = null): bool
    {
        $today = $date ?: date('Y-m-d');
        if ($today < (string) $this->getData('start_date') || $today > (string) $this->getData('end_date')) {
            return false;
        }
        if ((int) $this->getData('freq_type') === self::FREQ_DAILY) {
            return true;
        }
        $weekdays = $this->getData('weekdays');
        $weekday  = (int) date('N', strtotime($today));   // 1=周一 ... 7=周日
        return is_array($weekdays) && in_array($weekday, array_map('intval', $weekdays), true);
    }

    /**
     * 允许打卡的组织范围
     *
     * 空数组 = 全校。
     */
    public function scopeOrgIds(): array
    {
        $ids = $this->getData('scope_org_ids');
        return is_array($ids) ? array_values(array_filter(array_map('strval', $ids))) : [];
    }

    /** 当前阶段：upcoming / ongoing / ended */
    public function phase(?string $date = null): string
    {
        $today = $date ?: date('Y-m-d');
        if ($today < (string) $this->getData('start_date')) {
            return 'upcoming';
        }
        if ($today > (string) $this->getData('end_date')) {
            return 'ended';
        }
        return 'ongoing';
    }

    public function phaseText(?string $date = null): string
    {
        return match ($this->phase($date)) {
            'upcoming' => '未开始',
            'ended'    => '已结束',
            default    => (int) $this->getData('status') === self::STATUS_ENABLED ? '进行中' : '未发布',
        };
    }
}
