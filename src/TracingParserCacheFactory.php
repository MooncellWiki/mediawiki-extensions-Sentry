<?php

namespace MediaWiki\Extension\Sentry;

use MediaWiki\Parser\ParserCache;
use MediaWiki\Parser\ParserCacheFactory;
use MediaWiki\Parser\RevisionOutputCache;

/** ParserOutputAccess asks the factory directly, bypassing the default ParserCache service. */
final class TracingParserCacheFactory extends ParserCacheFactory {
	private array $caches = [];

	public function __construct( private ParserCacheFactory $factory ) {
	}

	public function getParserCache( string $name ): ParserCache {
		$this->caches[$name] ??= new TracingParserCache( $this->factory->getParserCache( $name ) );
		return $this->caches[$name];
	}

	public function getRevisionOutputCache( string $name ): RevisionOutputCache {
		return $this->factory->getRevisionOutputCache( $name );
	}
}
