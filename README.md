# Sentry

适用于 MediaWiki 1.43 的 Sentry 扩展。它捕获 MediaWiki 记录的异常和未被屏蔽的 PHP 错误，把同一次 Web 请求的错误、SDK 日志和性能剖析关联到同一条 trace。

## 安装

1. 在 MediaWiki 根目录检出扩展。使用 Mooncell 主仓库时，运行 `git submodule update --init extensions/Sentry`。其他安装可运行以下命令：

   ```sh
   git clone --branch REL1_43 https://github.com/MooncellWiki/mediawiki-extensions-Sentry.git extensions/Sentry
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

## 排查

- 从错误事件的 trace 链接查看已采样的 transaction 和性能剖析，也可按 `mw_request_id` 查找同一请求的事件。Web transaction 以入口命名，例如 `index` 或 `api`。
- 用 `mw.special=RunJobs` 筛选执行 `Special:RunJobs` 的 Web 请求。作业错误上的 `mw_job_request_id` 可追溯到提交该作业的请求。
- 扩展在 MediaWiki 校验扩展清单后初始化。如果启动时清单或依赖校验失败，查看 PHP 错误日志。

## 测试

在已安装开发依赖的 MediaWiki 根目录运行：

```sh
vendor/bin/phpunit extensions/Sentry/tests/phpunit/unit/RequestTraceTest.php
```

## 许可证

GPL-2.0-or-later
