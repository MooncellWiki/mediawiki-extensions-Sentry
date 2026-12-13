# Sentry

适用于 MediaWiki 1.43 的 Sentry 扩展。它捕获 MediaWiki 记录的异常和未被屏蔽的 PHP 错误，把同一次 Web 请求的错误、SDK 日志和性能剖析关联到同一条 trace。

## 安装

1. 在 MediaWiki 根目录检出扩展。使用 Mooncell 主仓库时，运行 `git submodule update --init extensions/Sentry`。其他安装可运行以下命令：

   ```sh
   git clone https://github.com/MooncellWiki/mediawiki-extensions-Sentry.git extensions/Sentry
   ```

2. 把 `extensions/Sentry/composer.json` 加入 MediaWiki 根目录 `composer.local.json` 的 `extra.merge-plugin.include`，然后运行 `composer update sentry/sentry --with-dependencies`。Mooncell 主仓库已包含此配置，使用其锁文件时运行 `composer install` 即可。
3. 在 `LocalSettings.php` 中先调用 `wfLoadExtension( 'Sentry' )`，以便捕获其他扩展注册时的错误。将项目 DSN 写入站点配置。Mooncell 各站使用 `docker-config` 仓库中的 `k8s/overlays/<站点>/post-config.php`。

   ```php
   $wgMooncellSentryDsn = 'https://examplePublicKey@o0.ingest.sentry.io/0';
   ```

## 配置

默认上报所有符合过滤条件的错误，采样 1% 的 Web 请求，并对其中 10% 采集性能剖析（需要 Excimer）。SDK 结构化日志默认开启。可用 `$wgMooncellSentryOptions` 覆盖 SDK 选项，例如：

```php
$wgMooncellSentryOptions = [ 'traces_sample_rate' => 0.05 ];
```

**从旧站点配置迁移时**，先部署含扩展的新镜像，保持扩展 DSN 为空，让原有 SDK 继续上报。随后在同一次配置变更中移除旧的 `Sentry\init()` 和 `LogException` 回调，设置 `$wgMooncellSentryDsn`，避免重复上报。回退旧镜像前，先恢复旧站点配置。

## 请求耗时

默认只为采样命中的 Web transaction 创建子 span。设 `$wgMooncellSentrySpans = false;` 可关闭下表中的埋点，保留请求级追踪、错误、日志和性能剖析。

| Sentry 中的 `span.op` | 计时范围 |
| --- | --- |
| `db.sql.query` | MediaWiki 数据库查询。描述只包含操作名和泛化 SQL 的哈希指纹，可按描述分组查重复查询。 |
| `cache.get`、`cache.set`、`cache.getmulti` 等 | `memcached-pecl` 后端耗时至少 1 ms 的操作。省略缓存键、值和 CAS 令牌。 |
| `mw.parser` | `ContentRenderer::getParserOutput`，包含下层的 SQL 和缓存操作。解析器提供计时报告时，可查看 `mw.parser.wall_ms` 和 `mw.parser.cpu_ms`。 |
| `mw.parser_cache.get` | `ParserCache::get` 和 `getDirty`。按 `cache.hit` 查看最终命中结果，`mw.allow_outdated` 表示是否允许旧内容。 |
| `mw.parser_cache.save` | `ParserCache::save` 调用，包含因过滤条件跳过写入的情况。 |

直接调用 `Parser::parse` 时，扩展会用 `ParserLimitReportPrepare` 提供的耗时补记 span。此时已执行的 SQL 和缓存操作仍挂在执行时的父 span 下。旧修订的 `RevisionOutputCache` 不在 ParserCache 埋点范围内。

每个采样请求默认最多记录 100 个 SQL 和 Memcached 子 span，解析和 ParserCache 另有 20 个。可在站点的 `LocalSettings.php` 或 Mooncell 的 `post-config.php` 中单独调整任一组。下例将两组上限分别调高到 250 和 50。

```php
$wgMooncellSentryMaxIoSpans = 250;
$wgMooncellSentryMaxParserSpans = 50;
```

请使用非负整数。设为 `0` 可关闭该组的子 span，负数或非整数按 `0` 处理。Sentry PHP SDK 4.34 和 4.40 默认每个事务最多记录 1,000 个子 span，所有埋点共享这一上限。

当扩展因上限省略子 span 时，请求上会出现 `mw.spans.io_limited = true` 或 `mw.spans.parser_limited = true`。低于 1 毫秒的 Memcached 操作不占额度。低于阈值或超过上限的 I/O 仍计入请求的 `mw.db.count`、`mw.db.duration_ms`、`mw.memcached.count` 和 `mw.memcached.duration_ms`。父 span 耗时包含子操作，排查时不要相加。

扩展保留已有的数据库 profiler 和自定义缓存实现。启用 SQL 埋点后，MediaWiki 会在调用 profiler 前泛化 SQL，未采样请求也可能产生这部分开销。

## 排查

- 从错误事件的 trace 链接查看已采样的 transaction 和性能剖析，也可按 `mw_request_id` 查找同一请求的事件。Web transaction 以入口命名，例如 `index` 或 `api`。
- 用 `mw.special=RunJobs` 筛选执行 `Special:RunJobs` 的 Web 请求。作业错误上的 `mw_job_request_id` 可追溯到提交该作业的请求。
- 扩展在 MediaWiki 校验扩展清单后初始化。如果启动时清单或依赖校验失败，查看 PHP 错误日志。

## 测试

在已安装开发依赖的 MediaWiki 根目录运行：

```sh
vendor/bin/phpunit extensions/Sentry/tests/phpunit/unit
```

## 许可证

GPL-2.0-or-later
