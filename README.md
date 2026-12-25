<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="赛博论坛连接器（CyberForums Connect）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# Cyberforums Connect

将 WordPress 站点与赛博论坛（Discourse）标准化对接的轻量开源插件，提供评论挂载、社区帖子聚合、轻反馈入口与可选身份桥接四个彼此独立的模块。

## 功能概览

1. **文章与产品页评论挂载（默认关闭）**
   - 支持兼容现有 `product-comments` 挂件模式与 Discourse 原生嵌入模式。
   - 内置冲突护栏：若站点已启用独立 `product-comments` 或 `forum-embed` 插件，自动跳过挂载，避免出现双评论框。
   - 支持按文章类型启用，并支持以每行 `slug=板块ID` 或 JSON 对象配置产品/分类到论坛板块的映射。

2. **社区帖子聚合短代码与区块（默认开启）**
   - 提供短代码 `[cyberforums_feed]`、`[cyberforums_embed]` 与原生 Gutenberg 动态区块 `cyberforums/feed`（零构建、无外部依赖）。
   - 仅拉取已校验的公网 HTTPS 论坛公开 JSON 接口，强制过滤隐藏、未列出、归档、私信与受保护分类帖子。
   - 内置 WordPress Transient 缓存（默认 600 秒，可配置 60 至 86400 秒）与 5 秒超时降级提示，远端异常时不影响主站渲染。

3. **全站轻反馈入口（默认开启）**
   - 提供短代码 `[cyberforums_feedback]` 及可选文章底部自动挂载。
   - 自动拼装 `/new-topic` 预填参数并严格脱敏（自动清除邮箱、IPv4、`/wp-admin` 路径、密钥与来源页查询参数）。
   - 支持白标模式：开启白标且未填写自定义反馈地址时自动隐藏，不泄露上游论坛链接。

4. **可选身份桥接（默认关闭）**
   - 提供 `cf_connect_login_url( $redirect )` 与 `cf_connect_profile_url( $username )` 辅助函数及对应过滤器，预留与 DeerLogin OIDC 的平滑衔接。

## 安装与配置

1. 将插件包上传至 WordPress 插件目录并启用。
2. 在后台进入 **设置 → 赛博论坛连接**，确认论坛主站地址（仅允许公网 HTTPS）并按需开启各模块。

## 短代码示例

```text
[cyberforums_feed category="wordpress" limit="6" order="latest" tag=""]
[cyberforums_embed category="wordpress" limit="6" order="votes"]
[cyberforums_feedback category_id="15" tags="bug" label="提交反馈"]
```

## 开发者过滤器

- `cf_connect_comments_conflict`：自定义评论挂载冲突判定。
- `cf_connect_comments_category_id`：自定义文章对应的论坛板块 ID。
- `cf_connect_oidc_enabled`：控制身份桥接开关状态。
- `cf_connect_oidc_login_url`：覆写 OIDC 登录地址。
- `cf_connect_oidc_profile_url`：覆写论坛用户主页地址。
- `cf_connect_updater_endpoint`：覆写更新元数据检查地址（仅限公网 HTTPS）。

## 本地开发与测试

```bash
# PHP 语法检查
find . -name '*.php' -exec php -l {} +

# 离线单元测试（零外部依赖）
php tests/run.php

# 前端脚本语法检查
node --check assets/js/cyberforums-connect-blocks.js
node --check assets/js/cyberforums-connect-comments.js

# 白名单打包生产 zip 与 sha256
bash scripts/build-zip.sh
```

## 许可证

本插件基于 GPLv2 or later 协议开源，详见 [LICENSE](LICENSE)。
