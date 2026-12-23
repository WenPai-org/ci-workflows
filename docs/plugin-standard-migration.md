# 文派标准插件可复用工作流迁移指南

本文档说明如何将 20 个文派核心插件仓库中原本各自维护的 120 至 180 行 `.forgejo/workflows/wenpai-admin-ui.yml` 平滑切换为 `WenPai-org/ci-workflows/.forgejo/workflows/plugin-standard.yml@main`，以及如何配置 Runner 宿主机持久缓存与集中升级 `wenpai-admin-ui` 版本。

## 一、设计收益与门禁执行顺序

统一接入 `plugin-standard.yml` 后，单个插件仓库的工作流声明可缩减至 15 行，所有质量门禁按耗时从快到慢串行执行，任一环节失败即刻停止后续重型步骤：

1. 代码检出（`actions/checkout@v4`，默认指向 `https://feicode.com` 本地镜像）
2. 工具链与 `/var/cache/wenpai-ci` 宿主机持久缓存可写性探测（无权限时自动回退至 `$HOME/.cache/wenpai-ci`）
3. 公开仓文档门禁（存在 `scripts/public-docs-gate.py` 时自动执行）
4. 全量 PHP 语法检查（优先 `parallel-lint`，回退 `php -l` 4 进程并发，自动排除 `vendor/` 与 `node_modules/`）
5. `wenpai-admin-ui` 套件完整性、`VERSION` 一致性、`VENDOR_MANIFEST.sha256` 逐文件哈希校验，以及拦截直接加载 `php/class-*.php`
6. `wenpai-admin-lint.py --plugin-root .` 后台 UI 规范扫描（默认开启 `--strict-colors` 与 `--strict-spacing`，可选串联仓库离线单测命令 `test_command`）
7. 可选 Semgrep WordPress 安全规则扫描（加载 `rules/semgrep-wordpress-security.yml`，Runner 未安装 `semgrep` 时输出 `::notice::` 提示，避免误阻断）
8. 可选 Composer 安装（强制 `COMPOSER_MAX_PARALLEL_HTTP=1`）及 PHPCS / PHPStan 静态分析（自动识别并挂载仓库根目录 `phpstan-baseline.neon`）
9. 可选 WordPress Plugin Check（仅当 `run_pcp: true` 且 Runner 已预装 `wp` 与 `plugin-check` 时运行）
10. `gitleaks` 密钥泄露扫描（无二进制时自动降级为高置信度脱敏特征扫描）

## 二、从旧版 120 行工作流平滑迁移步骤

### 第 1 步：核对插件仓前置条件

迁移前请在插件仓库根目录确认以下两项：

1. `lib/wenpai-admin-ui/VERSION` 已通过 `scripts/vendor-into-plugin.sh` 升级至当前基线版本 `0.17.0`，且目录内存在合法的 `VENDOR_MANIFEST.sha256`。
2. 产品 CSS 已通过严格模式校验：

```bash
python3 lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py --plugin-root . --strict-colors --strict-spacing
```

若个别历史插件尚处于过渡期，可在调用参数中显式传入 `strict_colors: false` 或 `strict_spacing: false` 临时豁免，整改完成后再恢复默认 `true`。

### 第 2 步：替换 `.forgejo/workflows/wenpai-admin-ui.yml`

直接复制本仓 `templates/plugin-standard-caller.yml` 覆盖插件仓原有的 `.forgejo/workflows/wenpai-admin-ui.yml`（或新建 `.forgejo/workflows/plugin-standard.yml` 并删除旧文件），将 `plugin_slug` 改为当前插件目录名：

```yaml
name: WenPai Plugin Standard CI

on:
  push:
    branches: [main, master]
  pull_request:
    branches: [main, master]

jobs:
  standard-gate:
    uses: WenPai-org/ci-workflows/.forgejo/workflows/plugin-standard.yml@main
    with:
      plugin_slug: wpbee
      run_phpcs: false
      run_phpstan: false
```

若插件仓同时具备离线单测、PHPCS 发版规则或 PHPStan 配置（兼容文派多站点与单站点插件），可按需补充参数：

```yaml
jobs:
  standard-gate:
    uses: WenPai-org/ci-workflows/.forgejo/workflows/plugin-standard.yml@main
    with:
      plugin_slug: wpcomments
      run_phpcs: true
      phpcs_standard: phpcs.release.xml.dist
      run_phpstan: true
      phpstan_config: phpstan.neon.dist
      test_command: "php tests/run.php"
```

> 注意：FeiCode 同实例调用 `workflow_call` 必须保持相对仓路径 `WenPai-org/ci-workflows/.forgejo/workflows/plugin-standard.yml@main`，切勿添加 `https://feicode.com/` 前缀。

### 第 3 步：参数对照表

| 输入参数 | 类型 | 默认值 | 用途说明 |
| --- | --- | --- | --- |
| `plugin_slug` | `string` | 必填 | 插件目录及包名标识（例如 `wpbee`、`wpcaptcha`） |
| `kit_version` | `string` | `'auto'` | 期望的 `wenpai-admin-ui` 版本号（默认 `auto` 按目标仓 `VERSION` + `VENDOR_MANIFEST.sha256` 校验，兼容显式锁定如 `'0.18.0'`） |
| `min_kit_version` | `string` | `'0.16.2'` | `kit_version` 为 `auto` 时的最低版本门槛（SemVer 下限，留空不限） |
| `kit_dir` | `string` | `'lib/wenpai-admin-ui'` | 插件内嵌套件目录路径 |
| `strict_colors` | `boolean` | `true` | 开启 `--strict-colors` 拦截产品 CSS 裸色值 |
| `strict_spacing` | `boolean` | `true` | 开启 `--strict-spacing` 拦截手写刻度间距 |
| `run_phpcs` | `boolean` | `false` | 安装 Composer 依赖并运行 PHPCS |
| `phpcs_standard` | `string` | `'phpcs.release.xml.dist'` | PHPCS 标准文件路径（缺失时自动回退 `phpcs.xml.dist`） |
| `run_phpstan` | `boolean` | `false` | 安装 Composer 依赖并运行 PHPStan（自动挂载 `phpstan-baseline.neon`） |
| `phpstan_config` | `string` | `'phpstan.neon.dist'` | PHPStan 配置文件路径 |
| `run_semgrep` | `boolean` | `true` | Runner 具备 `semgrep` 时扫描 5 类 WordPress 高频安全缺陷 |
| `run_pcp` | `boolean` | `false` | Runner 预装 `wp` 与 `plugin-check` 时执行官方插件规范检查 |
| `runs_on` | `string` | `'linux-arm64'` | 目标 Forgejo Runner 标签 |
| `test_command` | `string` | `''` | 可选附加离线单测或候选包自检命令 |

## 三、配置 Runner 宿主机 `/var/cache/wenpai-ci/` 持久缓存

为避免 20 个插件并发推送 PR 时重复拉取 Composer zip 包、npm 依赖与 WordPress 核心文件，工作流默认绑定以下三个宿主机缓存路径：

- `COMPOSER_CACHE_DIR=/var/cache/wenpai-ci/composer`
- `npm_config_cache=/var/cache/wenpai-ci/npm`
- `WP_CORE_CACHE_DIR=/var/cache/wenpai-ci/wp-core`

### 1. 宿主机（`host` 模式 Runner）目录初始化与权限配置

以 `forgejo-runner` 服务运行账号（假设运行用户与用户组为 `forgejo-runner:forgejo-runner`，请按宿主机 `ps -ef | grep act_runner` 实际用户替换）执行一次性初始化：

```bash
sudo install -d -m 2775 -o forgejo-runner -g forgejo-runner \
  /var/cache/wenpai-ci \
  /var/cache/wenpai-ci/composer \
  /var/cache/wenpai-ci/npm \
  /var/cache/wenpai-ci/wp-core \
  /var/cache/wenpai-ci/rules
```

`2775`（`setgid` 位）可保证同一 Runner 用户组下的子进程新建缓存文件自动继承组权限，多并发 Job 共享读写不会产生权限冲突。

### 2. 容器模式 Runner 挂载配置

若 Runner 采用 Docker 或 Podman 容器执行器，请在 `act_runner` 的 `config.yaml` 中将宿主机目录加入允许挂载卷：

```yaml
container:
  valid_volumes:
    - /var/cache/wenpai-ci
  options: -v /var/cache/wenpai-ci:/var/cache/wenpai-ci
```

### 3. 无权限环境的自动降级保障

工作流第 2 步内置了真实写探针（`.write-probe.$$`）：若临时测试机或未挂载卷的容器对 `/var/cache/wenpai-ci` 无写权限，脚本会自动切换到 `$HOME/.cache/wenpai-ci/{composer,npm,wp-core,rules}` 并写入 `$GITHUB_ENV`，全程不会因宿主机缓存目录未就绪而报错。

## 四、单处升级全车队 `kit_version` 标准流程

当 `WenPai-org/wenpai-admin-ui` 发布新版本（例如从 `0.17.0` 升级至 `0.18.0`）时，无需再逐个修改 20 个插件仓库的 CI 工作流文件：

1. **先批量同步套件产物**：使用 `wenpai-admin-ui` 提供的同步工具将新版 `lib/wenpai-admin-ui/`（含更新后的 `VERSION` 与 `VENDOR_MANIFEST.sha256`）推送至各插件特性分支；在合并前，如需在单个试点插件 PR 中提前验证新版套件，可仅在该试点仓临时传入 `kit_version: '0.18.0'`。
2. **单处切换全车队默认基线**：待新版套件准备就绪后，只需在 `WenPai-org/ci-workflows` 仓库修改 `.forgejo/workflows/plugin-standard.yml` 中的一行默认值：

```yaml
      kit_version:
        description: "期望的 wenpai-admin-ui 套件版本，单处升级即可同步全部接入仓库"
        required: false
        type: string
        default: '0.18.0'
```

3. **合并生效**：该变更合入 `WenPai-org/ci-workflows` 的 `main` 分支后，所有未硬编码覆盖 `kit_version` 的 20 个插件仓库在下一次 Push 或 Pull Request 时立即按新版本与新 `VENDOR_MANIFEST.sha256` 执行门禁校验。

## 五、Semgrep 安全规则审计豁免约定

`rules/semgrep-wordpress-security.yml` 默认拦截 5 类风险：

- `wp-ajax-missing-auth-or-nonce`：`wp_ajax_*` 回调缺少 `current_user_can()` 或 `check_ajax_referer()` / `wp_verify_nonce()`
- `wp-rest-permissive-permission-callback`：`register_rest_route()` 使用 `__return_true` 且未显式声明公开只读
- `wp-wpdb-direct-interpolation`：`$wpdb` 查询直接拼接或双引号插值变量而未调用 `$wpdb->prepare()`
- `wp-unescaped-superglobal-echo`：直接 `echo` / `print` 超全局变量且未调用 `esc_html()` / `esc_attr()` / `wp_kses_post()`
- `wp-unsafe-unserialize`：直接调用不带 `['allowed_classes' => false]` 的 `unserialize()` 或对外部输入调用 `maybe_unserialize()`

对于确属公开只读的 REST 路由（如健康探针或公开目录元数据），可在 `register_rest_route` 参数数组中显式添加 `'wenpai_public_readonly' => true`，或在对应行上方添加 `// nosemgrep: wp-rest-permissive-permission-callback` 并注明审计原因。
