<?php

use MediaWiki\Content\Content;
use MediaWiki\Content\Renderer\ContentRenderer;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Extension\Sentry\TracingContentRenderer;
use MediaWiki\Extension\Sentry\TracingParserCache;
use MediaWiki\HookContainer\HookRunner;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\PageRecord;
use MediaWiki\Page\PageReference;
use MediaWiki\Parser\ParserCache;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use Sentry\SentrySdk;

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

// No database required. Run a DB profiler callback during a render and cache the result.
$renderer = new TracingContentRenderer( new class( $profiler ) extends ContentRenderer {
	public function __construct( private array $profiler ) {
	}

	/** @inheritDoc */
	public function getParserOutput(
		Content $content, PageReference $page, $revision = null, ?ParserOptions $parserOptions = null, $hints = []
	): ParserOutput {
		$output = new ParserOutput();
		$output->resetParseStartTime();
		$scope = ( $this->profiler )( "role-primary: SELECT * FROM page WHERE page_title = 'private-title'" );
		unset( $scope );
		$output->recordTimeProfile();
		( new HookRunner( MediaWikiServices::getInstance()->getHookContainer() ) )
			->onParserLimitReportPrepare( null, $output );
		return $output;
	}
} );
$cache = new TracingParserCache( new class extends ParserCache {
	private $value = false;

	public function __construct() {
	}

	/** @inheritDoc */
	public function get( PageRecord $page, $popts, $useOutdated = false ) {
		return $this->value;
	}

	/** @inheritDoc */
	public function save( ParserOutput $parserOutput, PageRecord $page, $popts, $cacheTime = null, $revId = null ) {
		$this->value = $parserOutput;
	}

	/** @inheritDoc */
	public function getDirty( PageRecord $page, $popts ) {
		throw new RuntimeException( 'cache failure' );
	}
} );
$page = $services->getWikiPageFactory()->newFromTitle( Title::makeTitle( NS_MAIN, 'Fixture' ) );
$miss = $cache->get( $page, null );
$output = $renderer->getParserOutput( new WikitextContent( 'private-wikitext' ), $page );
$cache->save( $output, $page, null );
$hit = $cache->get( $page, null );
$hub = SentrySdk::getCurrentHub();
$parent = $hub->getSpan();
try {
	$cache->getDirty( $page, null );
} catch ( RuntimeException $e ) {
	wfSentryTestRecord( [
		'type' => 'result', 'miss' => $miss === false, 'hit' => $hit === $output,
		'exception' => $e->getMessage(), 'restored' => $hub->getSpan() === $parent,
	] );
}
