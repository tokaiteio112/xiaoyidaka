<?php
declare(strict_types=1);

namespace app\common\model;

class User extends BaseModel
{
    protected $name = 'users';

    protected $json = [];

    protected $hidden = [
        'student_no',
    ];

    public static function findByYbUserId(string $ybUserId): ?self
    {
        if ($ybUserId === '') {
            return null;
        }
        return self::where('yb_user_id', $ybUserId)->find();
    }

    public function activities(): array
    {
        return [];
    }
}
