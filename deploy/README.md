# deploy —— 宝塔部署物料

| 文件 | 用途 |
|---|---|
| `install.sh` | 一键部署脚本（生成 .env、导入库、建管理员、跑自检） |
| `nginx.conf` | 宝塔站点配置模板，整段替换到「网站 → 设置 → 配置文件」 |
| `.env.production.example` | 生产 `.env` 模板，手工部署时复制使用 |
| `package.sh` | 本地打包脚本，产出 `dist/checkin-<时间>.tar.gz` |
| `dist/` | 打包产物（不纳入版本管理） |

完整步骤见 **[docs/04-宝塔部署指南.md](../docs/04-宝塔部署指南.md)**。

## 最短路径

```bash
# 本地：打包（确保已 npm run build 过两个前端）
bash deploy/package.sh

# 服务器
cd /www/wwwroot/ && tar xzf checkin-xxxx.tar.gz && mv checkin-xxxx 你的域名
cd 你的域名
# 宝塔面板改站点配置为 deploy/nginx.conf（改域名/root/证书/PHP sock）
PHP_BIN=/www/server/php/82/bin/php bash deploy/install.sh
```

## 三个入口

| 地址 | 说明 |
|---|---|
| `/` | 302 → `/h5/`（轻应用带 verify_request 时先解密登录） |
| `/h5/` | 打卡端 + 发布端（Vue + Vant） |
| `/manage/` | 管理后台（Vue + Element Plus） |
| `/api/*`、`/admin-api/*` | ThinkPHP 接口 |

## 常用命令（在 server/ 下）

```bash
php think install:check                     # 部署自检
php think install:admin admin --password=xx # 建/重置管理员
php think clear                             # 清运行时缓存
```

## 后台账号

| 参数 | 说明 |
|---|---|
| `username`（位置参数） | 登录账号 |
| `--password` | 至少 6 位 |
| `--name` | 真实姓名 |
| `--org-id` / `--org-name` | 留空 = 校级；填写 = 院级（只能管本院任务、不能删除） |
| `--yb-user-id` | 绑定的易班用户 ID，绑定后该学生手机端有「发布端」入口 |

```bash
# 校级管理员
php think install:admin admin --password='强密码' --name='系统管理员'

# 院级管理员（计算机学院）
php think install:admin cs --password='强密码' --name='张老师' \
  --org-id=CN0001 --org-name='计算机学院'

# 绑定易班 ID（手机发布端）
php think install:admin admin --password='强密码' --name='系统管理员' --yb-user-id=12345678
```
