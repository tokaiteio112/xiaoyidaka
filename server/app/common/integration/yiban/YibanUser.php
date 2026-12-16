<?php
declare(strict_types=1);

namespace app\common\integration\yiban;

/**
 * 易班用户值对象
 */
final class YibanUser
{
    public function __construct(
        public readonly string $ybUserId,
        public readonly string $ybUsername = '',
        public readonly string $nickname = '',
        public readonly string $realName = '',
        public readonly string $schoolId = '',
        public readonly string $schoolName = '',
        public readonly string $college = '',
        public readonly string $className = '',
        public readonly string $orgId = '',
        public readonly string $avatar = '',
        public readonly int    $gender = 0,
        public readonly string $accessToken = '',
        public readonly string $studentNo = '',
    ) {
    }

    /**
     * 字段名以易班 wiki 为准：
     *   user/me        → yb_userid / yb_username / yb_usernick / yb_userhead / yb_schoolid / yb_schoolname
     *   user/verify_me → 额外给 yb_realname / yb_collegeid / yb_collegename /
     *                    yb_classid / yb_classname / yb_studentid / yb_identity
     *
     * 注意学院字段叫 yb_collegename，不是 yb_college；
     * 机构 ID 用 yb_collegeid（易班没有「机构树」接口，学院 ID 就是最细的归属）。
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['yb_userid'] ?? $data['userid'] ?? ''),
            (string) ($data['yb_username'] ?? ''),
            (string) ($data['yb_usernick'] ?? $data['nickname'] ?? ''),
            (string) ($data['yb_realname'] ?? $data['realname'] ?? ''),
            (string) ($data['yb_schoolid'] ?? ''),
            (string) ($data['yb_schoolname'] ?? ''),
            (string) ($data['yb_collegename'] ?? $data['yb_college'] ?? ''),
            (string) ($data['yb_classname'] ?? ''),
            (string) ($data['yb_orgid'] ?? $data['yb_collegeid'] ?? ''),
            (string) ($data['yb_userhead'] ?? ''),
            (int) ($data['yb_sex'] ?? 0),
            (string) ($data['access_token'] ?? ''),
            (string) ($data['yb_studentid'] ?? $data['student_no'] ?? ''),
        );
    }
}
