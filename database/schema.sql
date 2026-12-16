-- =============================================================
-- 小易打卡 · 数据库结构（单校版）
-- MySQL 8.0 / utf8mb4 / InnoDB
-- 说明：独立库 yiban_checkin，与「小易征集」互不影响
-- =============================================================

CREATE DATABASE IF NOT EXISTS `yiban_checkin`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `yiban_checkin`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------------------
-- 1. 系统配置
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `sys_config`;
CREATE TABLE `sys_config` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cfg_group`    VARCHAR(32)  NOT NULL DEFAULT 'site' COMMENT '分组 site/yiban/checkin',
  `cfg_key`      VARCHAR(64)  NOT NULL COMMENT '配置键',
  `cfg_value`    TEXT         NULL COMMENT '配置值（字符串或 JSON）',
  `is_sensitive` TINYINT      NOT NULL DEFAULT 0 COMMENT '1=敏感项，后台脱敏显示',
  `remark`       VARCHAR(255) NOT NULL DEFAULT '' COMMENT '说明',
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_group_key` (`cfg_group`, `cfg_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统配置';

-- -------------------------------------------------------------
-- 2. 后台账号（校级管理员 / 院级管理员）
--    org_id 为空 = 校级；非空 = 院级管理员，只能管本学院
--    yb_user_id 用于把易班账号和后台账号绑定，绑了之后在手机端
--    用易班登录就能看到「发布端」
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(64)  NOT NULL COMMENT '登录账号',
  `password`      VARCHAR(255) NOT NULL COMMENT 'bcrypt 哈希',
  `real_name`     VARCHAR(64)  NOT NULL DEFAULT '',
  `phone`         VARCHAR(20)  NOT NULL DEFAULT '',
  `role`          TINYINT      NOT NULL DEFAULT 1 COMMENT '1=管理员（校级/院级由 org_id 区分）',
  `org_id`        VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '所属易班学院ID，空=校级',
  `org_name`      VARCHAR(128) NOT NULL DEFAULT '' COMMENT '学院名称（冗余，列表展示用）',
  `yb_user_id`    VARCHAR(32)  NOT NULL DEFAULT '' COMMENT '绑定的易班用户ID，手机端据此识别发布权限',
  `status`        TINYINT      NOT NULL DEFAULT 1 COMMENT '1=启用 0=禁用',
  `last_login_at` DATETIME     NULL,
  `last_login_ip` VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_org` (`org_id`),
  KEY `idx_yb_user` (`yb_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台账号';

-- -------------------------------------------------------------
-- 3. 打卡用户（易班账号映射）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `yb_user_id`    VARCHAR(32)  NOT NULL COMMENT '易班用户ID，登录唯一标识',
  `yb_username`   VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '易班账号',
  `nickname`      VARCHAR(64)  NOT NULL DEFAULT '',
  `real_name`     VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '实名信息 user/verify_me',
  `student_no`    VARCHAR(32)  NOT NULL DEFAULT '',
  `phone`         VARCHAR(20)  NOT NULL DEFAULT '',
  `school_id`     VARCHAR(32)  NOT NULL DEFAULT '' COMMENT '易班学校ID',
  `school_name`   VARCHAR(128) NOT NULL DEFAULT '',
  `college`       VARCHAR(128) NOT NULL DEFAULT '' COMMENT '学院',
  `class_name`    VARCHAR(128) NOT NULL DEFAULT '' COMMENT '班级',
  `yb_org_id`     VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '易班机构ID（学院ID）',
  `avatar`        VARCHAR(500) NOT NULL DEFAULT '',
  `gender`        TINYINT      NOT NULL DEFAULT 0 COMMENT '0未知 1男 2女',
  `status`        TINYINT      NOT NULL DEFAULT 1 COMMENT '1正常 0禁用',
  `last_login_at` DATETIME     NULL,
  `last_login_ip` VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_yb_user` (`yb_user_id`),
  KEY `idx_org` (`yb_org_id`),
  KEY `idx_student_no` (`student_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打卡用户';

-- -------------------------------------------------------------
-- 4. 易班组织机构（学院列表，学生登录时自动沉淀）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `yb_org`;
CREATE TABLE `yb_org` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `yb_school_id`     VARCHAR(32)  NOT NULL DEFAULT '' COMMENT '易班学校ID',
  `yb_org_id`        VARCHAR(64)  NOT NULL COMMENT '易班机构ID',
  `parent_yb_org_id` VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '父机构ID，顶级为空',
  `name`             VARCHAR(128) NOT NULL DEFAULT '' COMMENT '机构名称',
  `org_type`         TINYINT      NOT NULL DEFAULT 3 COMMENT '1=学校 2=学院/部门 3=班级 4=其他',
  `level`            TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '层级，从1开始',
  `path`             VARCHAR(500) NOT NULL DEFAULT '' COMMENT '物化路径',
  `member_count`     INT UNSIGNED NOT NULL DEFAULT 0,
  `source`           VARCHAR(20)  NOT NULL DEFAULT 'verify_me' COMMENT 'yiban/verify_me/manual',
  `status`           TINYINT      NOT NULL DEFAULT 1,
  `synced_at`        DATETIME     NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_org` (`yb_org_id`),
  KEY `idx_parent` (`parent_yb_org_id`),
  KEY `idx_path` (`path`(191)),
  KEY `idx_type` (`org_type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='易班组织机构缓存';

-- -------------------------------------------------------------
-- 5. 打卡任务
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_tasks`;
CREATE TABLE `checkin_tasks` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`             VARCHAR(200) NOT NULL COMMENT '活动名称',
  `rule_text`         MEDIUMTEXT   NULL COMMENT '打卡规则说明',
  `cover`             VARCHAR(500) NOT NULL DEFAULT '' COMMENT '封面图',
  `start_date`        DATE         NOT NULL COMMENT '开始日期',
  `end_date`          DATE         NOT NULL COMMENT '结束日期',
  `freq_type`         TINYINT      NOT NULL DEFAULT 1 COMMENT '1=每天打卡 2=自定义周几',
  `weekdays`          JSON         NULL COMMENT '自定义周几 [1..7]，周一=1',
  `scope_org_ids`     JSON         NULL COMMENT '允许打卡的易班机构ID，空=全校',
  `status`            TINYINT      NOT NULL DEFAULT 1 COMMENT '1=启用 0=停用（未发布）',
  `sort`              INT          NOT NULL DEFAULT 0 COMMENT '排序，越小越前',
  `participant_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '打卡人数（冗余）',
  `record_count`      INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '打卡次数（冗余）',
  `created_by`        INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '创建管理员ID',
  `owner_org_id`      VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '发布单位：空=校级，非空=院级',
  `owner_org_name`    VARCHAR(128) NOT NULL DEFAULT '' COMMENT '发布单位名称（冗余）',
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_date` (`status`, `start_date`, `end_date`),
  KEY `idx_sort` (`sort`),
  KEY `idx_owner` (`owner_org_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打卡任务';

-- -------------------------------------------------------------
-- 6. 打卡时段（每日多时段）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_task_slots`;
CREATE TABLE `checkin_task_slots` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `task_id`    BIGINT UNSIGNED NOT NULL,
  `name`       VARCHAR(50)  NOT NULL COMMENT '时段名称，如「上午打卡」',
  `start_time` CHAR(5)      NOT NULL DEFAULT '00:00' COMMENT '开始时间 HH:MM',
  `end_time`   CHAR(5)      NOT NULL DEFAULT '23:59' COMMENT '结束时间 HH:MM',
  `sort`       INT          NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_task` (`task_id`, `sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打卡时段';

-- -------------------------------------------------------------
-- 7. 打卡记录
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_records`;
CREATE TABLE `checkin_records` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `task_id`      BIGINT UNSIGNED NOT NULL,
  `slot_id`      BIGINT UNSIGNED NOT NULL,
  `user_id`      BIGINT UNSIGNED NOT NULL,
  `checkin_date` DATE         NOT NULL COMMENT '打卡日期',
  `content`      TEXT         NULL COMMENT '打卡内容',
  `images`       JSON         NULL COMMENT '图片路径数组',
  `like_count`   INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '获赞数（冗余）',
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_slot_day` (`task_id`, `user_id`, `slot_id`, `checkin_date`),
  KEY `idx_task_time` (`task_id`, `created_at`),
  KEY `idx_task_date` (`task_id`, `checkin_date`),
  KEY `idx_user_task` (`user_id`, `task_id`),
  KEY `idx_like` (`like_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打卡记录';

-- -------------------------------------------------------------
-- 8. 点赞
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_likes`;
CREATE TABLE `checkin_likes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `record_id`  BIGINT UNSIGNED NOT NULL,
  `task_id`    BIGINT UNSIGNED NOT NULL,
  `user_id`    BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_record_user` (`record_id`, `user_id`),
  KEY `idx_task_user` (`task_id`, `user_id`),
  KEY `idx_record` (`record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打卡点赞';

-- -------------------------------------------------------------
-- 9. 宣传位 Banner
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_banners`;
CREATE TABLE `checkin_banners` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`      VARCHAR(100) NOT NULL DEFAULT '' COMMENT '标语',
  `subtitle`   VARCHAR(200) NOT NULL DEFAULT '' COMMENT '副标语',
  `image`      VARCHAR(500) NOT NULL DEFAULT '' COMMENT '背景图/形象图',
  `link_url`   VARCHAR(500) NOT NULL DEFAULT '' COMMENT '跳转链接',
  `sort`       INT          NOT NULL DEFAULT 0,
  `status`     TINYINT      NOT NULL DEFAULT 1 COMMENT '1=启用 0=停用',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sort` (`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='宣传位';

-- -------------------------------------------------------------
-- 10. 访问量（PV / UV）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `checkin_views`;
CREATE TABLE `checkin_views` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `task_id`    BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0=应用首页',
  `user_id`    BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0=未登录',
  `ip`         VARCHAR(45)  NOT NULL DEFAULT '',
  `view_date`  DATE         NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_task_date` (`task_id`, `view_date`),
  KEY `idx_date_user` (`view_date`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='访问量记录';

-- -------------------------------------------------------------
-- 11. 易班活跃度上报日志（预留）
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `yb_active_log`;
CREATE TABLE `yb_active_log` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`        BIGINT UNSIGNED NOT NULL,
  `yb_user_id`     VARCHAR(32)  NOT NULL DEFAULT '',
  `action`         VARCHAR(32)  NOT NULL COMMENT 'login/view/checkin/like',
  `object_type`    VARCHAR(32)  NOT NULL DEFAULT '' COMMENT 'task/record',
  `object_id`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `idempotent_key` VARCHAR(128) NOT NULL COMMENT '幂等键',
  `report_status`  TINYINT      NOT NULL DEFAULT 0 COMMENT '0=待上报 1=成功 2=失败 3=无需上报',
  `report_msg`     VARCHAR(255) NOT NULL DEFAULT '',
  `retry_count`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `reported_at`    DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_idempotent` (`idempotent_key`),
  KEY `idx_status` (`report_status`, `created_at`),
  KEY `idx_user_action` (`user_id`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='易班活跃度上报日志（预留）';

-- -------------------------------------------------------------
-- 12. 登录令牌
-- -------------------------------------------------------------
DROP TABLE IF EXISTS `auth_tokens`;
CREATE TABLE `auth_tokens` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_type`  VARCHAR(16)  NOT NULL COMMENT 'user=打卡用户 admin=后台账号',
  `user_id`    BIGINT UNSIGNED NOT NULL,
  `token`      CHAR(64)     NOT NULL COMMENT '随机令牌',
  `expires_at` DATETIME     NOT NULL,
  `ip`         VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_token` (`token`),
  KEY `idx_user` (`user_type`, `user_id`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='登录令牌';

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================
-- 初始数据
-- =============================================================
INSERT INTO `sys_config` (`cfg_group`, `cfg_key`, `cfg_value`, `is_sensitive`, `remark`) VALUES
('site',    'name',              '小易打卡', 0, '应用名称'),
('site',    'logo',              '',         0, '应用 Logo'),
('site',    'school_name',       '',         0, '学校名称'),
('yiban',   'app_id',            '',         0, '易班 AppID'),
('yiban',   'app_secret',        '',         1, '易班 AppSecret'),
('yiban',   'callback',          '',         0, 'OAuth 回调地址'),
('yiban',   'school_id',         '',         0, '易班学校ID'),
('checkin', 'max_images',        '9',        0, '单次打卡最多上传图片数'),
('checkin', 'content_required',  '0',        0, '打卡内容是否必填（0=文字和图片至少填一项）'),
('checkin', 'community_enabled', '1',        0, '是否开放打卡社区与排行榜');

INSERT INTO `checkin_banners` (`title`, `subtitle`, `image`, `link_url`, `sort`, `status`) VALUES
('我要坚持来打卡，每天进步一点点', '小易陪你养成好习惯', '', '', 0, 1);
