=== Cyberforums Connect ===
Contributors: wenpai, cyberforums
Tags: discourse, forum, comments, community, feedback
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

将 WordPress 站点与赛博论坛（Discourse）标准化对接，提供文章评论挂载、社区帖子聚合区块与短代码、轻反馈入口及可选身份桥接。

== Description ==

Cyberforums Connect（赛博论坛连接器）是将 WordPress 站点与赛博论坛（Discourse）标准化对接的轻量开源插件，提供四个彼此独立的功能模块：

* **文章与产品页评论挂载**：兼容产品评论挂件与 Discourse 原生嵌入两种模式，内置冲突护栏自动避让独立评论插件，支持按文章类型与板块映射挂载。
* **社区帖子聚合短代码与区块**：提供 `[cyberforums_feed]`、`[cyberforums_embed]` 短代码与原生 Gutenberg 动态区块 `cyberforums/feed`，仅拉取已校验的公网 HTTPS 公开主题，内置缓存与 5 秒短超时优雅降级。
* **全站轻反馈入口**：提供 `[cyberforums_feedback]` 预填发帖按钮与可选正文底栏自动挂载，自动脱敏邮箱、IP、后台路径与令牌参数，完整支持文派生态白标隐藏规范。
* **可选身份桥接**：预留 `cf_connect_login_url()` 与 `cf_connect_profile_url()` 辅助接口，便于主题与扩展按需衔接统一登录。

== Installation ==

1. 上传插件包至 `/wp-content/plugins/cyberforums-connect` 目录（或通过 WordPress 后台上传 ZIP 安装）并启用。
2. 进入「设置 → 赛博论坛连接」（或文派叶子统一收纳菜单下的「赛博论坛连接」），确认公网 HTTPS 论坛主站地址并按需开启各功能模块。

== Changelog ==

= 1.1.1 =
* 升级内置 `wenpai-admin-ui` 至 `0.15.0`，对齐文派 L0 菜单收纳、白标显示与站点脱敏诊断契约。
* 加固自更新器被动钩子、`wenpai_updater_override` 让权与 15 分钟负缓存，杜绝 `admin_init` 同步外部 HTTP 请求。
* 补齐独立 `uninstall.php` 卸载清理、Forgejo CI 工作流与白名单确定性发版校验脚本。

= 1.1.0 =
* 升级接入 `wenpai-admin-ui` 三分栏后台设置界面与分标签独立保存。

= 1.0.0 =
* 初始公开发布：支持评论挂载、社区帖子聚合短代码与 Gutenberg 区块、脱敏轻反馈入口与可选 OIDC 身份桥接。
