<?php
declare(strict_types=1);

namespace app\common\model;

use think\Model;

/**
 * 模型基类：统一时间字段与 JSON 字段约定
 */
abstract class BaseModel extends Model
{
    // 使用 datetime 类型的时间字段
    protected $autoWriteTimestamp = 'datetime';

    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    // 需要自动 json 编解码的字段
    protected $json = [];

    // json 字段解析为关联数组
    protected $jsonAssoc = true;

    /**
     * 只输出这些字段（子类覆盖）
     */
    public function visibleFields(array $fields): static
    {
        return $this->visible($fields);
    }
}
