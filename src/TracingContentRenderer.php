<?php

namespace MediaWiki\Extension\Sentry;

use MediaWiki\Content\Content;
use MediaWiki\Content\Renderer\ContentRenderer;
use MediaWiki\Page\PageReference;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;

/** Scope rendering around the service call, including nested parses and exception paths. */
final class TracingContentRenderer extends ContentRenderer {
	public function __construct( private ContentRenderer $renderer ) {
	}

	/** @inheritDoc */
	public function getParserOutput(
		Content $content,
		PageReference $page,
		$revision = null,
		?ParserOptions $parserOptions = null,
		$hints = []
	): ParserOutput {
		$spans = Hooks::spans();
		if ( !$spans ) {
			return $this->renderer->getParserOutput( $content, $page, $revision, $parserOptions, $hints );
		}
		return $spans->measure( 'mw.parser', 'ContentRenderer::getParserOutput',
			fn () => $this->renderer->getParserOutput( $content, $page, $revision, $parserOptions, $hints ) );
	}
}
