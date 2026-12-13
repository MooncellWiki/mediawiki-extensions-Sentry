<?php

namespace MediaWiki\Extension\Sentry;

use MediaWiki\Page\PageRecord;
use MediaWiki\Parser\ParserCache;
use MediaWiki\Parser\ParserCacheFilter;
use MediaWiki\Parser\ParserCacheMetadata;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use Sentry\Tracing\Span;

/** Trace the final lookup result, after expiry, option and RejectParserCacheValue checks. */
final class TracingParserCache extends ParserCache {
	public function __construct( private ParserCache $cache ) {
	}

	/** @inheritDoc */
	public function get( PageRecord $page, $popts, $useOutdated = false ) {
		return $this->lookup( 'get', $useOutdated, fn () => $this->cache->get( $page, $popts, $useOutdated ) );
	}

	/** @inheritDoc */
	public function getDirty( PageRecord $page, $popts ) {
		return $this->lookup( 'getDirty', true, fn () => $this->cache->getDirty( $page, $popts ) );
	}

	private function lookup( string $method, bool $useOutdated, callable $read ): mixed {
		$spans = Hooks::spans();
		if ( !$spans ) {
			return $read();
		}
		return $spans->measure( 'mw.parser_cache.get', "ParserCache::$method",
			static function ( ?Span $span ) use ( $read, $useOutdated ) {
				$result = $read();
				$span?->setData( [ 'cache.hit' => $result !== false, 'mw.allow_outdated' => $useOutdated ] );
				return $result;
			} );
	}

	/** @inheritDoc */
	public function save( ParserOutput $parserOutput, PageRecord $page, $popts, $cacheTime = null, $revId = null ) {
		$spans = Hooks::spans();
		if ( !$spans ) {
			return $this->cache->save( $parserOutput, $page, $popts, $cacheTime, $revId );
		}
		return $spans->measure( 'mw.parser_cache.save', 'ParserCache::save',
			fn () => $this->cache->save( $parserOutput, $page, $popts, $cacheTime, $revId ) );
	}

	/** Keep filters, metadata and process-local cache state on the original instance. */
	public function setFilter( ParserCacheFilter $filter ): void {
		$this->cache->setFilter( $filter );
	}

	/** @inheritDoc */
	public function deleteOptionsKey( PageRecord $page ) {
		return $this->cache->deleteOptionsKey( $page );
	}

	public function getMetadata( PageRecord $page, int ...$staleConstraint ): ?ParserCacheMetadata {
		// The core default is a private constant. Preserve omission of the argument.
		return $this->cache->getMetadata( $page, ...$staleConstraint );
	}

	public function makeParserOutputKey(
		PageRecord $page, ParserOptions $options, ?array $usedOptions = null
	): string {
		return $this->cache->makeParserOutputKey( $page, $options, $usedOptions );
	}

	/** @inheritDoc */
	public function getCacheStorage() {
		return $this->cache->getCacheStorage();
	}
}
