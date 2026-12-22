# 赛博论坛连接器（CyberForums Connect）代理执行契约

- 仓元唯一真源：`wenpai-plugin.json`（`slug=cyberforums-connect` / `channel=wenpai` / `multisite_profile=M2`）。
- 文档链接规则：插件内所有面向用户的文档与帮助链接统一指向 `https://wpcy.com/document`（写作源在 `docs.cocobook.com`，经 `wpdocs` 渲染至 `wpcy.com`）；公开仓 `docs/` 目录仅允许保留 `docs/README.md`。
- 统一验证入口：
  - `bash scripts/gate.sh lint`
  - `bash scripts/gate.sh test`
  - `bash scripts/gate.sh package`
  - `bash scripts/gate.sh verify-all`
- 模块化与目录红线：
  - 单个非第三方业务代码文件严格控制在 `<=500L`。
  - 严禁手工修改 `lib/wenpai-admin-ui/`，保持 `VENDOR_MANIFEST.sha256` 完整一致。
  - 严禁暂存或打包 `vendor/`、`node_modules/`、`.codegraph/`、`__pycache__/`。
  - 严禁在后台或前台渲染钩子中发起同步外部 HTTP 请求；多站点配置读写遵循 `MultisiteOptionStore` 规范。
- 本仓专项红线：保持模块化行数单测（`<=500L`）全绿，诊断导出与反馈载荷严禁泄露 OIDC 客户端密钥或 API 凭据。
