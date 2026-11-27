# Sentry

适用于 MediaWiki 1.43 的 Sentry 扩展。它捕获 MediaWiki 记录的异常和未被屏蔽的 PHP 错误，把同一次 Web 请求的错误、SDK 日志和性能剖析关联到同一条 trace。可在 Sentry 中按 `mw_request_id` 检索，或用 `mw.special=RunJobs` 筛选执行作业的 Web 请求。

## 安装

1. 在 MediaWiki 根目录检出扩展。使用 Mooncell 主仓库时，运行 `git submodule update --init extensions/Sentry`。其他安装可运行以下命令：

   ```sh
   git clone --branch REL1_43 https://github.com/MooncellWiki/mediawiki-extensions-Sentry.git extensions/Sentry
   ```

2. 把 `extensions/Sentry/composer.json` 加入 MediaWiki 根目录 `composer.local.json` 的 `extra.merge-plugin.include`，然后运行 `composer update sentry/sentry --with-dependencies`。Mooncell 主仓库已包含此配置，使用其锁文件时运行 `composer install` 即可。
3. 在 `LocalSettings.php` 中优先加载扩展，以便捕获其他扩展注册回调里的错误。站点配置中填写项目 DSN：

   ```php
   wfLoadExtension( 'Sentry' );
   $wgMooncellSentryDsn = 'https://examplePublicKey@o0.ingest.sentry.io/0';
   ```

## 配置

默认上报所有符合过滤条件的错误，采样 1% 的 Web 请求，并对其中 10% 采集性能剖析（需要 Excimer）。SDK 结构化日志默认开启。可用 `$wgMooncellSentryOptions` 覆盖 SDK 选项，例如：

```php
$wgMooncellSentryOptions = [ 'traces_sample_rate' => 0.05 ];
```

从站点配置迁移时，先部署扩展并保留空 DSN，此时已初始化的 SDK 可以继续追踪请求。再移除站点原有的 SDK 初始化和 `LogException` 捕获回调，同时设置 `$wgMooncellSentryDsn`，避免重复上报。

## 测试

在已安装开发依赖的 MediaWiki 根目录运行：

```sh
vendor/bin/phpunit extensions/Sentry/tests/phpunit/unit/RequestTraceTest.php
```

## 许可证

GPL-2.0-or-later
