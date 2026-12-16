# 小易打卡

易班线上打卡轻应用（单校版）。学生在易班 APP / 微信公众号里参加打卡、发图文动态、互相点赞；
校/院易班工作站可以在 PC 后台或手机「发布端」发布打卡任务并查看数据。

```
小易打卡/
├── server/          ThinkPHP 8 后端（api 打卡端 + admin 后台/发布端）
├── web/h5/          打卡端 + 发布端（Vue 3 + Vant 4）
├── web/admin/       管理后台（Vue 3 + Element Plus）
├── database/        schema.sql（12 张表 + 初始配置）
├── deploy/          nginx.conf / install.sh / package.sh
└── docs/            设计方案 / 接口契约 / 宝塔部署指南
```

## 三个角色

| 角色 | 手机端 | 后台 | 数据范围 |
|---|---|---|---|
| 普通学生 | 打卡端 | — | 仅允许范围内的任务 |
| 院级管理员 | 打卡端 + 发布端 | 可登录 | 仅本院任务，**不能删除** |
| 校级管理员 | 打卡端 + 发布端 | 全部 | 全校，**唯一可删除任务与记录** |

## 本地开发

依赖：PHP 8.1+（含 pdo_mysql / mbstring / fileinfo）、MySQL 8、Node 20+。

```bash
# 1. 数据库（示例为本机 3307 实例）
mysql -h127.0.0.1 -P3307 -uyiban -p < database/schema.sql

# 2. 后端
cd server
cp ../deploy/.env.production.example .env   # 再把 APP_DEBUG 改成 true
php think install:admin admin --password=admin123
php -S 127.0.0.1:8896 -t public public/router.php

# 3. 前端
cd web/h5    && npm i && npm run build      # 产物进 server/public/h5
cd web/admin && npm i && npm run build      # 产物进 server/public/manage

# 4. 网关（PHP 内置服务器单线程，浏览器并发会挂住，需经网关）
PORT=8897 UPSTREAM_PORT=8896 node checkin-gateway.mjs
```

浏览器打开 `http://127.0.0.1:8897/`：打卡端 `/h5/`，后台 `/manage/`。

本地联调登录：`.env` 里 `APP_DEBUG=true` + `YIBAN_MOCK=true`，
登录页点「易班账号登录」会进入本地模拟授权页；也可用 `POST /api/auth/dev-login`
直接造一个学生账号。**上线前必须把这两项改成 false。**

## 文档

- [系统设计方案](docs/01-系统设计方案.md)
- [接口契约](docs/02-接口契约.md)
- [宝塔部署指南](docs/04-宝塔部署指南.md)
